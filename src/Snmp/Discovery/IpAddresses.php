<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\ArpEntry;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\IpAddress;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\IpMib\IpAddressType;
use OpenSolutions\Parley\Snmp\Mib\IpMib\IpNetToMediaType;
use OpenSolutions\Parley\Snmp\Mib\IpMib\IpNetToPhysicalType;

/**
 * IP-MIB has a newer set of tables which also have IPv6. Some devices only have the older ones, or only have IPv6 in the new ones.
 *
 * @internal
 */
final class IpAddresses
{
    /**
     * @return array<int, list<IpAddress>> By ifIndex
     */
    public static function find(Client $client): array
    {
        $found = [];
        foreach ($client->mibs()->ipMib()->ipAddressTable()->valid() as $row) {
            $address = Address::ip($row->addr);
            // this can also have broadcast addresses
            if ($address !== null && $row->ifIndex > 0 && in_array($row->type, [IpAddressType::unicast, IpAddressType::anycast, null], true)) {
                // the prefix is a row of another table, and the last part of its index is the length
                $length = preg_match('/^1\.3\.6\.1\.2\.1\.4\.32\.1\..+\.(\d+)$/', $row->prefix ?? '', $m) === 1 ? (int) $m[1] : null;
                $found[$row->ifIndex][$address] = new IpAddress($address, $length);
            }
        }

        foreach ($client->mibs()->ipMib()->ipAddrTable()->valid() as $row) {
            if ($row->ifIndex > 0 && ($found[$row->ifIndex][$row->addr] ?? null)?->prefixLength === null) {
                $found[$row->ifIndex][$row->addr] = new IpAddress($row->addr, Address::prefixLength($row->netMask));
            }
        }

        return array_map(array_values(...), $found);
    }

    /**
     * @return list<ArpEntry>
     */
    public static function arp(Client $client, Device $device): array
    {
        $found = [];
        $add = function (int $ifIndex, ?string $ip, ?string $mac, bool $isStatic) use ($device, &$found): void {
            // without a MAC address, it did not get an answer
            if ($ip !== null && strlen($mac ?? '') === 6 && trim((string) $mac, "\0") !== '') {
                $found["$ifIndex $ip"] ??= new ArpEntry($ip, Address::mac((string) $mac), $device->linked($ifIndex), $isStatic);
            }
        };

        foreach ($client->mibs()->ipMib()->ipNetToPhysicalTable()->valid() as $row) {
            if (!in_array($row->type, [IpNetToPhysicalType::invalid, IpNetToPhysicalType::local], true)) {
                $add($row->ifIndex, Address::ip($row->netAddress), $row->physAddress?->bytes, $row->type === IpNetToPhysicalType::static);
            }
        }
        foreach ($client->mibs()->ipMib()->ipNetToMediaTable()->valid() as $row) {
            if ($row->type !== IpNetToMediaType::invalid) {
                $add($row->ifIndex, $row->netAddress, $row->physAddress?->bytes, $row->type === IpNetToMediaType::static);
            }
        }

        return array_values($found);
    }
}
