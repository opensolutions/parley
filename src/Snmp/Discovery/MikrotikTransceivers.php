<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Lane;
use Parley\Network\Reading;
use Parley\Network\Transceiver;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\MikrotikMib\BoolValue;
use Parley\Snmp\Mib\MikrotikMib\MtxrOpticalTableEntry;

/**
 * RouterOS has power in 1/1000ths of a dBm, voltage in millivolts, and the rest in whole degrees and milliamps. There are no limits.
 * With a transceiver that has a number of lanes, each of those has an interface.
 *
 * @internal
 */
final class MikrotikTransceivers
{
    /**
     * @param array<string, int> $names The ifIndex of interfaces by name
     * @return array<int, Transceiver|null> By ifIndex. This has every port that one can go in to, and null for those which are empty.
     */
    public static function find(Client $client, array $names): array
    {
        $found = [];
        foreach ($client->mibs()->mikrotikMib()->mtxrOpticalTable()->valid('name') as $row) {
            $ifIndex = $names[$row->name ?? ''] ?? null;
            if ($ifIndex !== null) {
                $found[$ifIndex] = self::transceiver($row);
            }
        }

        return $found;
    }

    private static function transceiver(MtxrOpticalTableEntry $row): ?Transceiver
    {
        $vendor = Hardware::text($row->vendorName);
        $serialNumber = Hardware::text($row->vendorSerial);

        // older versions do not say if there is one, nor whose it is
        if ($vendor === null && $serialNumber === null && ($row->temperature ?: $row->supplyVoltage ?: $row->txBiasCurrent ?: 0) === 0) {
            return null;
        }

        // copper has zero for all of these
        $hasLight = ($row->wavelength ?: $row->txBiasCurrent ?: $row->txPower ?: $row->rxPower ?: 0) !== 0;

        return new Transceiver(
            self::reading($row->temperature, 1, 'C'),
            self::reading($row->supplyVoltage, 1000, 'V'),
            $hasLight ? [new Lane(
                1,
                // it has zero when there is no light, which would otherwise be a lot of it
                $row->rxPower === 0 && $row->rxLoss === BoolValue::true ? new Reading(Reading::NO_LIGHT, 'dBm') : self::reading($row->rxPower, 1000, 'dBm'),
                self::reading($row->txPower, 1000, 'dBm'),
                self::reading($row->txBiasCurrent, 1, 'mA'),
            )] : [],
            $vendor,
            Hardware::text($row->vendorPartNumber),
            $serialNumber,
        );
    }

    private static function reading(?int $value, int $divisor, string $unit): ?Reading
    {
        return $value === null || $value === 0 ? null : new Reading($value / $divisor, $unit);
    }
}
