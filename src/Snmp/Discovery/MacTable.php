<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Exception\TimeoutException;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\MacTableEntry;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VlanType;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VtpVlanState;
use OpenSolutions\Parley\Snmp\Mib\QBridgeMib\Dot1qTpFdbEntry;
use OpenSolutions\Parley\Snmp\Mib\Table;
use OpenSolutions\Parley\Snmp\Mib\TimetraServMib\TlsFdbLocale;
use OpenSolutions\Parley\Snmp\Mib\TimetraServMib\TlsFdbType;
use OpenSolutions\Parley\Snmp\Transport\VlanTransport;

/**
 * There are two standard MIBs for this, and vendors do slightly different things with both:
 *
 * - Q-BRIDGE-MIB has VLANs. Each table of addresses has an ID, and something else says which VLANs use it:
 *   - dot1qVlanFdbId, by the standard;
 *   - nothing (Dell FTOS), in which case the ID is that of the VLAN;
 *   - Juniper's own MIBs. There is one from before ELS and another since, of which older versions leave out the table's ID.
 * - BRIDGE-MIB does not (Extreme, older Brocade), except with Cisco where there is a copy of the whole MIB for each VLAN. Extreme
 *   also have their own MIB, which does.
 *
 * Huawei and Nokia SR OS only have their own.
 *
 * Much of this was learned from IXP Manager's update-l2database.pl.
 *
 * @internal
 */
final class MacTable
{
    private function __construct(private readonly Client $client, private readonly Discoverer $discoverer, private readonly Device $device)
    {
    }

    /**
     * @param int|null $vlan Just this one, or null for all of them
     * @return list<MacTableEntry>
     */
    public static function find(Client $client, Discoverer $discoverer, Device $device, ?int $vlan = null): array
    {
        $table = new self($client, $discoverer, $device);

        return $table->cisco($vlan)
            ?: $table->extreme($vlan)
            ?: $table->huawei($vlan)
            ?: $table->nokia($vlan)
            ?: $table->standard($client, $discoverer->bridgePorts(), $vlan)
            ?: $table->withVlans($table->bridge($client, $discoverer->bridgePorts(), null), $vlan);
    }

    /**
     * @return list<MacTableEntry>
     */
    private function standard(Client $client, BridgePorts $ports, ?int $vlan): array
    {
        $vlans = $this->vlans();
        $rows = [];

        if ($vlan !== null) {
            // much quicker on a big switch
            $ids = array_keys(array_filter($vlans, fn (array $of) => in_array($vlan, $of, true)));
            if (!isset($vlans[$vlan])) {
                $ids[] = $vlan;
            }
            foreach ($ids as $id) {
                $part = iterator_to_array(new Table($client->transport, Dot1qTpFdbEntry::class, (string) $id));
                $rows += array_filter($part, fn (Dot1qTpFdbEntry $row) => $row->port !== null);
            }
        }

        // HP Comware does not support asking for part of the table
        if ($rows === []) {
            $rows = iterator_to_array($client->mibs()->qBridgeMib()->dot1qTpFdbTable());
        }

        $entries = [];
        foreach ($rows as $index => $row) {
            [$id, $address] = explode('.', (string) $index, 2) + [1 => ''];
            $id = (int) $id;
            $of = $vlans[$id] ?? ($id >= 1 && $id <= 4094 ? [$id] : []);
            if ($vlan !== null && !in_array($vlan, $of, true) && ($of !== [] || isset($vlans[$id]))) {
                continue;
            }

            $entries[] = $this->entry(
                self::address($address),
                count($of) === 1 ? $of[0] : null, // VLANs can share a table, and then nothing says which of them it is
                $ports->find($row->port),
                $row->raw('status') === null ? null : $row->status?->name ?? '',
                $row->port ?? 0,
            );
        }

        return array_values(array_filter($entries));
    }

    /**
     * @return array<int, list<int>> The VLANs which use each table, by its ID. Empty if it is known that none do.
     */
    private function vlans(): array
    {
        $vlans = [];
        foreach ($this->discoverer->isFrom(Discoverer::JUNIPER) ? $this->discoverer->juniperVlans() : [] as $vlan) {
            $vlans[$vlan['table']] ??= [];
            if ($vlan['id'] > 0) {
                $vlans[$vlan['table']][$vlan['id']] = $vlan['id'];
            }
        }

        if ($vlans === []) {
            // the same VLAN can be here more than once, as the index also has when it last changed
            foreach ($this->discoverer->vlanTable()->valid() as $row) {
                if ($row->fdbId !== null) {
                    $vlans[$row->fdbId][$row->index] = $row->index;
                }
            }
        }

        return array_map(array_values(...), $vlans);
    }

    /**
     * @return list<MacTableEntry>
     */
    private function cisco(?int $vlan): array
    {
        if (!$this->client->transport instanceof VlanTransport || !$this->discoverer->hasMibsForEachVlan()) {
            return [];
        }

        if ($vlan !== null) {
            $client = new Client($this->client->transport->forVlan($vlan));

            return $this->bridge($client, new BridgePorts($client, $this->discoverer), $vlan)
                ?: $this->standard($client, new BridgePorts($client, $this->discoverer), $vlan);
        }

        $entries = [];
        $answers = 0;
        $failures = [];
        foreach ($this->discoverer->vtpVlanTable()->valid() as $row) {
            if ($row->type !== VlanType::ethernet || $row->state !== VtpVlanState::operational) {
                continue;
            }

            try {
                $client = new Client($this->client->transport->forVlan($row->index));
                array_push($entries, ...$this->bridge($client, new BridgePorts($client, $this->discoverer), $row->index));
                $answers++;
            } catch (TimeoutException $e) {
                // they do not answer for a VLAN which is not in use. If they never do then waiting for each would take minutes.
                $failures[] = $e;
                if ($answers === 0 && count($failures) === 3) {
                    break;
                }
            }
        }

        if ($answers === 0 && $failures !== []) {
            throw $failures[0];
        }

        return $entries;
    }

    /**
     * @return list<MacTableEntry>
     */
    private function extreme(?int $vlan): array
    {
        if (!$this->discoverer->isFrom(Discoverer::EXTREME)) {
            return [];
        }

        $vlans = $this->discoverer->extremeVlanTable();
        $entries = [];
        foreach ($this->client->mibs()->extremeFdbMib()->extremeFdbMacExosFdbTable()->valid() as $row) {
            $id = $vlans->row($row->vlanIfIndex)->vlanId;
            if ($vlan === null || $id === null || $id === $vlan) {
                $status = $row->raw('status') === null ? null : $row->status?->name ?? '';
                $entries[] = $this->entry((string) $row->macAddress, $id, $row->portIfIndex > 0 ? $row->portIfIndex : null, $status, $row->portIfIndex ?? 0);
            }
        }

        return array_values(array_filter($entries));
    }

    /**
     * Those which are learned are in one table, and all of them, but slower to get, are in another
     *
     * @return list<MacTableEntry>
     */
    private function huawei(?int $vlan): array
    {
        if (!$this->discoverer->isFrom(Discoverer::HUAWEI)) {
            return [];
        }

        $mib = $this->client->mibs()->huaweiL2mamMib();
        $entries = [];
        foreach ($mib->hwdbDynFdbTable()->valid() as $row) {
            if ($vlan === null || $row->fdbVlanId === $vlan) {
                $address = (string) $row->fdbMac;
                $entries["$row->fdbVlanId $address"] = $this->entry($address, $row->fdbVlanId ?: null, $row->fdbPort ?: null, null, $row->fdbPort ?? 0);
            }
        }
        // these are from the config, or are kept once they are learned
        foreach ($mib->hwCfgMacAddrQueryTable()->valid() as $row) {
            $address = (string) $row->macAddr;
            if (($vlan === null || $row->vlanId === $vlan) && $row->ifIndex > 0) {
                $entries["$row->vlanId $address"] ??= $this->entry($address, $row->vlanId ?: null, $row->ifIndex, 'mgmt', $row->ifIndex);
            }
        }

        return array_values(array_filter($entries));
    }

    /**
     * SR OS has these by service. What is in a service is an access point: a port and the tag which is used on it.
     *
     * @return list<MacTableEntry>
     */
    private function nokia(?int $vlan): array
    {
        if (!$this->discoverer->isFrom(Discoverer::NOKIA)) {
            return [];
        }

        $entries = [];
        foreach ($this->client->mibs()->timetraServMib()->tlsFdbInfoTable()->valid('portId') as $row) {
            // the others are on another router, or are its own
            if ($row->locale !== TlsFdbLocale::sap) {
                continue;
            }

            $tag = Vlans::nokiaTag($row->encapValue);
            if ($vlan === null || $tag === $vlan) {
                $status = in_array($row->type, [TlsFdbType::static, TlsFdbType::condStatic], true) ? 'mgmt' : 'learned';
                $entries[] = $this->entry((string) $row->macAddr, $tag, $row->portId, $status, $row->portId ?? 0);
            }
        }

        return array_values(array_filter($entries));
    }

    /**
     * If an interface is in just one VLAN then that is where its addresses are
     *
     * @param list<MacTableEntry> $entries
     * @param int|null $only
     * @return list<MacTableEntry>
     */
    private function withVlans(array $entries, ?int $only): array
    {
        $of = [];
        foreach ($entries === [] ? [] : $this->device->vlans as $id => $vlan) {
            foreach (array_keys($vlan->interfaces->all()) as $ifIndex) {
                $of[$ifIndex][] = $id;
            }
        }

        $found = [];
        foreach ($entries as $entry) {
            $vlans = $of[$entry->interface->ifIndex ?? 0] ?? [];
            if ($only === null || $vlans === [] || in_array($only, $vlans, true)) {
                $found[] = count($vlans) === 1
                    ? new MacTableEntry($entry->macAddress, $vlans[0], $entry->interface, $entry->isStatic)
                    : $entry;
            }
        }

        return $found;
    }

    /**
     * @return list<MacTableEntry>
     */
    private function bridge(Client $client, BridgePorts $ports, ?int $vlan): array
    {
        $entries = [];
        foreach ($client->mibs()->bridgeMib()->dot1dTpFdbTable() as $index => $row) {
            // some number the rows instead
            $address = self::address((string) $index) ?? self::bytes($row->raw('address'));
            $status = $row->raw('status') === null ? null : $row->status?->name ?? '';
            $entries[] = $this->entry($address, $vlan, $ports->find($row->port), $status, $row->port ?? 0);
        }

        return array_values(array_filter($entries));
    }

    /**
     * @param string|null $status Null if the device does not say, as this is not something that all of them have
     */
    private function entry(?string $address, ?int $vlan, ?int $ifIndex, ?string $status, int $port): ?MacTableEntry
    {
        // its own addresses, for which the port is zero, and those which are no longer in use
        if ($address === null || in_array($status, ['self', 'invalid'], true) || ($status === null && $port === 0)) {
            return null;
        }

        return new MacTableEntry($address, $vlan, $ifIndex === null ? null : $this->device->linked($ifIndex), $status === 'mgmt');
    }

    /**
     * @param string $index The address as part of an OID. Some have its length first, which they should not.
     */
    private static function address(string $index): ?string
    {
        $ids = explode('.', $index);
        if (count($ids) === 7 && $ids[0] === '6') {
            array_shift($ids);
        }

        return count($ids) === 6 ? self::bytes(implode('', array_map(fn (string $id) => chr((int) $id), $ids))) : null;
    }

    private static function bytes(int|float|string|null $bytes): ?string
    {
        return is_string($bytes) && strlen($bytes) === 6 ? Address::mac($bytes) : null;
    }
}
