<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\Lane;
use OpenSolutions\Parley\Network\Reading;
use OpenSolutions\Parley\Network\Transceiver;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\TimetraPortMib\TmnxDDMLaneEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraPortMib\TmnxDigitalDiagMonitorEntry;

/**
 * SR OS has these as they are within the transceiver (SFF-8472): temperature in 1/256ths of a degree, voltage in units of 100
 * microvolts, bias in units of two microamps and power in units of 0.1 microwatts.
 *
 * @internal
 */
final class NokiaTransceivers
{
    /**
     * @param array<string, int> $names The ifIndex of interfaces by name
     * @return array<int, Transceiver> By ifIndex
     */
    public static function find(Client $client, array $names): array
    {
        $mib = $client->mibs()->timetraPortMib();
        $ports = $mib->tmnxPortTable();

        // the transceivers with more than one lane have those in another table
        $lanes = [];
        foreach ($mib->tmnxDDMLaneTable()->valid() as $row) {
            $lanes[$row->tmnxPortPortID][$row->id] = new Lane(
                $row->id,
                self::power($row->rxOpticalPower, self::laneLimits($row, 'rxOpticalPwr')),
                self::power($row->txOutputPower, self::laneLimits($row, 'txOutputPower')),
                self::reading($row->txBiasCurrent, self::laneLimits($row, 'txBiasCurrent'), 500, 'mA'),
            );
        }

        $found = [];
        foreach ($mib->tmnxDigitalDiagMonitorTable()->valid() as $index => $row) {
            $id = $row->tmnxPortPortID;
            $port = $ports->row($index);
            if (($row->supplyVoltage ?? 0) === 0 && !isset($lanes[$id])) {
                continue; // there is nothing in it, or it does not measure anything
            }

            $of = $lanes[$id] ?? [];
            ksort($of);
            // copper has zero for all of these, including the limits
            if ($of === [] && array_filter([$row->rxOpticalPower, $row->txOutputPower, $row->txBiasCurrent, ...self::limits($row, 'txOutputPower')]) !== []) {
                $of = [new Lane(
                    1,
                    self::power($row->rxOpticalPower, self::limits($row, 'rxOpticalPower')),
                    self::power($row->txOutputPower, self::limits($row, 'txOutputPower')),
                    self::reading($row->txBiasCurrent, self::limits($row, 'txBiasCurrent'), 500, 'mA'),
                )];
            }

            $transceiver = new Transceiver(
                self::reading($row->temperature, self::limits($row, 'temp'), 256, 'C'),
                self::reading($row->supplyVoltage, self::limits($row, 'supplyVoltage'), 10_000, 'V'),
                array_values($of),
                null,
                Hardware::text($port->transceiverModelNumber),
                Hardware::text($port->sfpVendorSerialNum),
            );

            // with newer hardware, 1/1/c1 is what it is plugged in to and 1/1/c1/1, etc. are the ports
            $found[$id] = $transceiver;
            $name = array_search($id, $names, true);
            for ($i = 1; $name !== false && isset($names["$name/$i"]); $i++) {
                $found[$names["$name/$i"]] = $transceiver;
            }
        }

        return $found;
    }

    /** @return list<?int> */
    private static function limits(TmnxDigitalDiagMonitorEntry $row, string $name): array
    {
        return [$row->{$name . 'LowAlarm'}, $row->{$name . 'LowWarning'}, $row->{$name . 'HiWarning'}, $row->{$name . 'HiAlarm'}];
    }

    /** @return list<?int> */
    private static function laneLimits(TmnxDDMLaneEntry $row, string $name): array
    {
        return [$row->{$name . 'LowAlarm'}, $row->{$name . 'LowWarn'}, $row->{$name . 'HiWarn'}, $row->{$name . 'HiAlarm'}];
    }

    /** @param list<?int> $limits */
    private static function power(?int $value, array $limits): ?Reading
    {
        $dbm = fn (?int $n) => $n === null ? null : Reading::dbm($n / 10_000);

        return $value === null ? null : new Reading($dbm($value), 'dBm', ...array_filter($limits) === [] ? [] : array_map($dbm, $limits));
    }

    /** @param list<?int> $limits */
    private static function reading(?int $value, array $limits, int $divisor, string $unit): ?Reading
    {
        $divide = fn (?int $n) => $n === null ? null : round($n / $divisor, 4);

        // all zero is none
        return $value === null ? null : new Reading($divide($value), $unit, ...array_filter($limits) === [] ? [] : array_map($divide, $limits));
    }
}
