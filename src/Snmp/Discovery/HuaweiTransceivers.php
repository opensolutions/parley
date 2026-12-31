<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\Lane;
use OpenSolutions\Parley\Network\Reading;
use OpenSolutions\Parley\Network\Transceiver;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\HuaweiEntityExtentMib\HwOpticalModuleInfoEntry;

/**
 * Temperatures are in degrees and voltage in millivolts. Power and bias are in different units on different models, although the
 * newer objects, for each lane, are always in hundredths of a dBm and in milliamps.
 *
 * @internal
 */
final class HuaweiTransceivers
{
    /**
     * @return array<int, Transceiver> By ifIndex
     */
    public static function find(Client $client, Hardware $hardware): array
    {
        $found = [];
        foreach ($client->mibs()->huaweiEntityExtentMib()->hwOpticalModuleInfoTable() as $index => $row) {
            $voltage = self::real($row->opticalVoltage) ?? 0;
            // those without a transceiver, or with one which does not measure anything, have zeros, -1 or -255
            if ($voltage <= 0) {
                continue;
            }

            $transceiver = new Transceiver(
                self::real($row->opticalTemperature) === null ? null : new Reading($row->opticalTemperature, 'C'),
                new Reading($voltage / 1000, 'V'),
                self::lanes($row),
                Hardware::text($row->opticalVenderName),
                Hardware::text($row->opticalVenderPn),
                Hardware::text($row->opticalVendorSn),
            );
            foreach ($hardware->where($hardware->parts->row($index)) as [$ifIndex]) {
                $found[$ifIndex] = $transceiver;
            }
        }

        return $found;
    }

    /** @return list<Lane> */
    private static function lanes(HwOpticalModuleInfoEntry $row): array
    {
        $rxLimits = self::limits($row->opticalRxLowThreshold, $row->opticalRxLowWarnThreshold, $row->opticalRxHighWarnThreshold, $row->opticalRxHighThreshold);
        $txLimits = self::limits($row->opticalTxLowThreshold, $row->opticalTxLowWarnThreshold, $row->opticalTxHighWarnThreshold, $row->opticalTxHighThreshold);

        $rx = self::numbers($row->opticalLaneRxPower);
        $tx = self::numbers($row->opticalLaneTxPower);
        $bias = self::numbers($row->opticalLaneBiasCurrent);

        // and those without lanes, where only dBm can be negative and otherwise it is in microwatts
        if ($rx === [] && $tx === []) {
            $power = [self::real($row->opticalRxPower), self::real($row->opticalTxPower)];
            if (($power[0] ?? 0) === 0 && ($power[1] ?? 0) === 0) {
                return [];
            }
            $isDbm = min($power[0] ?? 0, $power[1] ?? 0) < 0;
            [$rx, $tx] = array_map(fn (?int $n) => $n === null ? [] : [$isDbm ? $n : 100 * Reading::dbm($n / 1000)], $power);
        }
        if ($bias === [] && self::real($row->opticalBiasCurrent) !== null) {
            // no laser needs a whole amp, nor works with less than one milliamp
            $bias = [$row->opticalBiasCurrent > 1000 ? $row->opticalBiasCurrent / 1000 : $row->opticalBiasCurrent];
        }

        $lanes = [];
        for ($i = 0; $i < max(count($rx), count($tx)); $i++) {
            $lanes[] = new Lane(
                $i + 1,
                isset($rx[$i]) ? new Reading(max(Reading::NO_LIGHT, round($rx[$i] / 100, 2)), 'dBm', ...$rxLimits) : null,
                isset($tx[$i]) ? new Reading(max(Reading::NO_LIGHT, round($tx[$i] / 100, 2)), 'dBm', ...$txLimits) : null,
                isset($bias[$i]) ? new Reading((float) $bias[$i], 'mA') : null,
            );
        }

        return $lanes;
    }

    /**
     * @return list<?float> In dBm. They have -1 for one that there is not, and zero for all of them if there are none.
     */
    private static function limits(?int ...$limits): array
    {
        $limits = array_map(fn (?int $n) => $n === -1 ? null : self::real($n), $limits);

        return array_filter($limits) === [] ? [null, null, null, null] : array_map(fn (?int $n) => $n === null ? null : $n / 100, array_values($limits));
    }

    /** @return list<float> From text such as -587.40,-601.21 */
    private static function numbers(?string $text): array
    {
        $numbers = array_values(array_filter(array_map(trim(...), explode(',', $text ?? '')), is_numeric(...)));

        return array_map(floatval(...), $numbers);
    }

    /** They use the biggest and smallest numbers for one that there is not */
    private static function real(?int $value): ?int
    {
        return $value === null || abs($value) >= 0x7FFFFFFF ? null : $value;
    }
}
