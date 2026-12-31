<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\Lane;
use OpenSolutions\Parley\Network\Reading;
use OpenSolutions\Parley\Network\Transceiver;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use OpenSolutions\Parley\Snmp\Mib\JuniperDomMib\JnxDomCurrentEntry;
use OpenSolutions\Parley\Snmp\Mib\JuniperDomMib\JnxDomCurrentLaneEntry;

/**
 * Juniper have their own MIB, JUNIPER-DOM-MIB, which is by interface.
 *
 * It uses zero for things which are not measured. That is also 0 dBm, which is a lot of light.
 *
 * @internal
 */
final class JuniperTransceivers
{
    /**
     * @param array<int, EntPhysicalEntry> $modules By ifIndex
     * @return array<int, Transceiver> By ifIndex
     */
    public static function find(Client $client, array $modules): array
    {
        $mib = $client->mibs()->juniperDomMib();

        /** @var array<int, array<int, JnxDomCurrentLaneEntry>> $lanes */
        $lanes = [];
        foreach ($mib->jnxDomModuleLaneTable() as $lane) {
            $lanes[$lane->ifIndex][$lane->laneIndex] = $lane;
        }

        $transceivers = [];
        foreach ($mib->jnxDomCurrentTable() as $ifIndex => $readings) {
            // without a voltage, it does not measure anything
            $measures = ($readings->currentModuleVoltage ?? 0) !== 0;

            $transceivers[$ifIndex] = new Transceiver(
                $measures ? self::reading($readings, 'ModuleTemperature', $readings->currentModuleTemperature, 'C', 1) : null,
                $measures ? self::reading($readings, 'ModuleVoltage', $readings->currentModuleVoltage, 'V', 1000) : null,
                $measures ? self::lanes($readings, $lanes[$ifIndex] ?? []) : [],
                Hardware::text(($modules[$ifIndex] ?? null)?->mfgName),
                Hardware::text(($modules[$ifIndex] ?? null)?->modelName),
                Hardware::text(($modules[$ifIndex] ?? null)?->serialNum),
            );
        }

        return $transceivers;
    }

    /**
     * @param array<int, JnxDomCurrentLaneEntry> $lanes By number, from 0. Those with a single lane can have none.
     * @return list<Lane>
     */
    private static function lanes(JnxDomCurrentEntry $module, array $lanes): array
    {
        if ($lanes === []) {
            return [self::lane(
                1,
                $module,
                $module->currentRxLaserPower,
                $module->currentTxLaserOutputPower,
                $module->currentTxLaserBiasCurrent,
            )];
        }

        ksort($lanes);

        return array_map(fn (JnxDomCurrentLaneEntry $lane) => self::lane(
            $lane->laneIndex + 1,
            $module,
            $lane->currentLaneRxLaserPower,
            $lane->currentLaneTxLaserOutputPower,
            $lane->currentLaneTxLaserBiasCurrent,
        ), array_values($lanes));
    }

    private static function lane(int $number, JnxDomCurrentEntry $module, ?int $rx, ?int $tx, ?int $bias): Lane
    {
        // the laser is off, for which there can still be a few microamps
        if ($bias !== null && $bias < 100 && $tx === 0) {
            $tx = null;
            $rx = $rx === 0 ? null : $rx;
        }

        return new Lane(
            $number,
            self::reading($module, 'RxLaserPower', $rx, 'dBm', 100),
            self::reading($module, 'TxLaserOutputPower', $tx, 'dBm', 100),
            self::reading($module, 'TxLaserBiasCurrent', $bias, 'mA', 1000),
        );
    }

    /**
     * @param string $name As in the module's columns, which have the limits for all of its lanes
     */
    private static function reading(JnxDomCurrentEntry $module, string $name, ?int $value, string $unit, int $divisor): ?Reading
    {
        if ($value === null) {
            return null;
        }

        $limit = fn (string $which): ?int => $module->{"current$name{$which}Threshold"};
        $limits = [$limit('LowAlarm'), $limit('LowWarning'), $limit('HighWarning'), $limit('HighAlarm')];
        if (array_filter($limits) === []) {
            $limits = [null, null, null, null]; // all zero is none
        }

        return new Reading($value / $divisor, $unit, ...array_map(fn (?int $l) => $l === null ? null : $l / $divisor, $limits));
    }
}
