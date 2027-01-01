<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Capability;
use Parley\Network\Neighbour;
use Parley\Network\NeighbourProtocol;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\CiscoCdpMib\CdpCacheEntry;
use Parley\Snmp\Mib\LldpMib\LldpPortIdSubtype;
use Parley\Snmp\Mib\LldpMib\LldpRemEntry;
use Parley\Snmp\Mib\Table;
use Parley\Snmp\Mib\TimetraLldpMib\TmnxLldpRemEntry;

/**
 * LLDP is the standard, and CDP is Cisco's
 *
 * @internal
 */
final class Neighbours
{
    private const array CDP_CAPABILITIES = [
        0x01 => Capability::Router,
        0x02 => Capability::Bridge, // transparent
        0x04 => Capability::Bridge, // source route
        0x08 => Capability::Bridge, // a switch
        0x10 => Capability::StationOnly, // a host
        0x40 => Capability::Repeater,
        0x80 => Capability::Telephone,
    ];

    /**
     * @return array<int, list<Neighbour>> By ifIndex
     */
    public static function find(Client $client, Discoverer $discoverer): array
    {
        // that table has those from CDP too
        $mikrotik = $discoverer->isFrom(Discoverer::MIKROTIK) ? self::mikrotik($client) : [];
        if ($mikrotik !== []) {
            return $mikrotik;
        }

        $neighbours = self::lldp($client, $discoverer);

        foreach ($client->mibs()->ciscoCdpMib()->cdpCacheTable()->valid('deviceId') as $row) {
            $cdp = self::cdp($row);

            // many devices send both, and so this would be the same one again. Only CDP says what it is, and its native VLAN.
            $same = array_find_key(
                $neighbours[$row->ifIndex] ?? [],
                fn (Neighbour $lldp) => Neighbour::key($lldp->name) !== '' && Neighbour::key($lldp->name) === Neighbour::key($cdp->name),
            );
            if ($same === null) {
                $neighbours[$row->ifIndex][] = $cdp;
            } else {
                $lldp = $neighbours[$row->ifIndex][$same];
                $neighbours[$row->ifIndex][$same] = new Neighbour(
                    $lldp->protocol,
                    $lldp->name,
                    $lldp->port ?? $cdp->port,
                    $lldp->portDescription,
                    $lldp->description ?? $cdp->description,
                    $cdp->platform,
                    $lldp->chassisId,
                    $lldp->addresses === [] ? $cdp->addresses : $lldp->addresses,
                    $lldp->capabilities === [] ? $cdp->capabilities : $lldp->capabilities,
                    $cdp->nativeVlan,
                    $lldp->portId,
                );
            }
        }

        return $neighbours;
    }

    /**
     * @return array<int, list<Neighbour>> By ifIndex
     */
    private static function lldp(Client $client, Discoverer $discoverer): array
    {
        $remote = $client->mibs()->lldpMib()->lldpRemTable();
        if (count($remote) === 0) {
            return $discoverer->isFrom(Discoverer::NOKIA) ? self::nokia($client) : [];
        }

        $addresses = [];
        foreach ($client->mibs()->lldpMib()->lldpRemManAddrTable()->valid() as $row) {
            $address = self::managementAddress($row->addrSubtype, $row->addr);
            if ($address !== null) {
                $addresses["$row->lldpRemTimeMark.$row->lldpRemLocalPortNum.$row->lldpRemIndex"][] = $address;
            }
        }

        $ports = self::lldpPorts($client, $discoverer);
        $neighbours = [];
        foreach ($remote->valid() as $index => $row) {
            $ifIndex = $ports($row->localPortNum);
            if ($ifIndex !== null) {
                $neighbours[$ifIndex][] = self::neighbour($row, $addresses[$index] ?? []);
            }
        }

        return $neighbours;
    }

    /**
     * SR OS has a copy of the standard table but with the interface, and with another part to the index for each of the addresses
     * that LLDP can be sent to
     *
     * @return array<int, list<Neighbour>> By ifIndex
     */
    private static function nokia(Client $client): array
    {
        $mib = $client->mibs()->timetraLldpMib();

        $addresses = [];
        foreach ($mib->tmnxLldpRemManAddrTable()->valid() as $row) {
            $address = self::managementAddress($row->addrSubtype, $row->addr);
            if ($address !== null) {
                $addresses["$row->tmnxLldpRemTimeMark.$row->ifIndex.$row->tmnxLldpRemLocalDestMACAddress.$row->tmnxLldpRemIndex"][] = $address;
            }
        }

        $neighbours = [];
        foreach ($mib->tmnxLldpRemTable()->valid() as $index => $row) {
            // the same one can use more than one of those
            $neighbours[$row->ifIndex]["$row->chassisId $row->portId"] ??= self::neighbour($row, $addresses[$index] ?? []);
        }

        return array_map(array_values(...), $neighbours);
    }

    /**
     * RouterOS has a table of its own with what it finds using any protocol. What it has in LLDP-MIB has more about some of those, with the
     * same number at the end of the index, but often does not say which interface it is.
     *
     * @return array<int, list<Neighbour>> By ifIndex
     */
    private static function mikrotik(Client $client): array
    {
        $rows = [];
        foreach ($client->mibs()->lldpMib()->lldpRemTable() as $index => $row) {
            $parts = explode('.', (string) $index);
            $rows[(int) end($parts)] = $row;
        }

        $neighbours = [];
        foreach ($client->mibs()->mikrotikMib()->mtxrNeighborTable()->valid('interfaceID') as $index => $row) {
            $lldp = isset($rows[$index]) && $rows[$index]->chassisIdSubtype !== null ? self::neighbour($rows[$index], []) : null;
            $address = in_array($row->ipAddress, [null, '', '0.0.0.0'], true) ? null : $row->ipAddress;

            $neighbours[$row->interfaceID ?? 0][] = new Neighbour(
                $lldp === null ? NeighbourProtocol::Mndp : NeighbourProtocol::Lldp,
                // some switches have more after the end of theirs
                $lldp === null ? Hardware::text($row->identity) : Hardware::text(explode("\0", $lldp->name ?? '')[0]) ?? Hardware::text($row->identity),
                $lldp?->port,
                $lldp?->portDescription,
                $lldp->description ?? Hardware::text($row->version),
                Hardware::text($row->platform),
                $lldp->chassisId ?? ($row->macAddress === null ? null : (string) $row->macAddress),
                $address === null ? [] : [$address],
                $lldp->capabilities ?? [],
                portId: $lldp?->portId,
            );
        }

        return $neighbours;
    }

    private static function managementAddress(int $type, string $address): ?string
    {
        return in_array($type, [1, 2], true) ? Address::ip($address) : null; // IPv4 and IPv6
    }

    /**
     * @param list<string> $addresses
     */
    private static function neighbour(LldpRemEntry|TmnxLldpRemEntry $row, array $addresses): Neighbour
    {
        $description = Hardware::text($row->portDesc);
        $id = self::id($row->portIdSubtype?->name, $row->portId);
        // Junos and SR OS have the ifIndex as the ID, and servers a MAC address. The description is then the name or, with Junos,
        // whatever is in its config.
        $isName = match ($row->portIdSubtype) {
            LldpPortIdSubtype::macAddress, LldpPortIdSubtype::networkAddress => false,
            LldpPortIdSubtype::local => !ctype_digit($id ?? ''),
            default => true,
        };
        // SR OS: 1/1/2, 10-Gig Ethernet, "to another"
        $name = preg_match('/^(\S+\/\S+), [^,]*\bEthernet\b/', $description ?? '', $m) === 1 ? $m[1] : $description;

        return new Neighbour(
            NeighbourProtocol::Lldp,
            Hardware::text($row->sysName),
            $isName ? $id ?? $name : $name ?? $id,
            $description,
            Hardware::text($row->sysDesc),
            null,
            self::id($row->chassisIdSubtype?->name, $row->chassisId),
            $addresses,
            self::lldpCapabilities($row),
            portId: $id,
        );
    }

    /**
     * LLDP has its own port numbers. The standard has nothing to say which interfaces they are, except for what each is called.
     *
     * @return \Closure(int): ?int The ifIndex for a port number
     */
    private static function lldpPorts(Client $client, Discoverer $discoverer): \Closure
    {
        $local = $client->mibs()->lldpMib()->lldpLocPortTable();
        $names = $discoverer->names();
        $interfaces = $discoverer->ifTable();

        return function (int $number) use ($local, $names, $interfaces, $discoverer): ?int {
            $port = $local->row($number);
            $id = Hardware::text($port->id) ?? '';

            if ($port->idSubtype === LldpPortIdSubtype::macAddress) {
                $same = [];
                foreach ($interfaces as $ifIndex => $interface) {
                    if ($interface->physAddress?->bytes === $port->id) {
                        $same[] = $ifIndex;
                    }
                }
                // many devices have the same address on a number of interfaces
                if (count($same) === 1) {
                    return $same[0];
                }
            } elseif (isset($names[$id])) {
                return $names[$id];
            } elseif ($port->idSubtype === LldpPortIdSubtype::local && self::exists($interfaces, $id)) {
                return (int) $id; // Junos
            }

            return $names[Hardware::text($port->desc) ?? '']
                ?? $discoverer->bridgePorts()->find($number)
                ?? (self::exists($interfaces, (string) $number) ? $number : null);
        };
    }

    private static function exists(Table $interfaces, string $ifIndex): bool
    {
        return ctype_digit($ifIndex) && $interfaces->row($ifIndex)->type !== null;
    }

    private static function id(?string $type, ?string $id): ?string
    {
        return match (true) {
            $type === 'macAddress' && strlen($id ?? '') === 6 => Address::mac((string) $id),
            // MikroTik has it as text
            $type === 'macAddress' && preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $id ?? '') === 1 => strtolower((string) $id),
            // the first byte is the type of address
            $type === 'networkAddress' => Address::ip(substr($id ?? '', 1)) ?? Hardware::text($id),
            default => Hardware::text($id),
        };
    }

    /** @return list<Capability> */
    private static function lldpCapabilities(LldpRemEntry|TmnxLldpRemEntry $row): array
    {
        return array_values(array_filter(array_map(fn (\UnitEnum $c) => Capability::tryFrom($c->name), $row->sysCapEnabled ?? [])));
    }

    private static function cdp(CdpCacheEntry $row): Neighbour
    {
        // up to four bytes, with the flags at the end
        $flags = (int) hexdec(bin2hex($row->capabilities ?? ''));
        $capabilities = array_filter(self::CDP_CAPABILITIES, fn (int $flag) => ($flags & $flag) !== 0, ARRAY_FILTER_USE_KEY);

        $addresses = array_filter([Address::ip($row->primaryMgmtAddr), Address::ip($row->secondaryMgmtAddr), Address::ip($row->address)]);

        return new Neighbour(
            NeighbourProtocol::Cdp,
            // NX-OS adds its serial number
            Hardware::text($row->sysName) ?? Hardware::text(preg_replace('/\([^()]*\)$/', '', $row->deviceId ?? '')),
            Hardware::text($row->devicePort),
            null,
            Hardware::text($row->version),
            Hardware::text($row->platform),
            null,
            array_values(array_unique($addresses)),
            array_values(array_unique($capabilities, SORT_REGULAR)),
            $row->nativeVLAN === 0 ? null : $row->nativeVLAN,
        );
    }
}
