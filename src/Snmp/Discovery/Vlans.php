<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\Vlan;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VlanTrunkPortDynamicStatus;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VlanType;
use OpenSolutions\Parley\Snmp\Mib\HuaweiL2ifMib\HwL2IfPortType;

/**
 * Q-BRIDGE-MIB is the standard. Cisco IOS and Extreme do not use it.
 *
 * @internal
 */
final class Vlans
{
    /**
     * @return array<int, Vlan> By VLAN ID
     */
    public static function find(Client $client, Discoverer $discoverer, Device $device): array
    {
        $vlans = match (true) {
            $discoverer->isFrom(Discoverer::CISCO) => self::cisco($client, $discoverer),
            $discoverer->isFrom(Discoverer::EXTREME) => self::extreme($client, $discoverer),
            $discoverer->isFrom(Discoverer::HUAWEI) => self::huawei($client),
            $discoverer->isFrom(Discoverer::NOKIA) => self::nokia($client),
            default => [],
        } ?: self::standard($client, $discoverer);
        ksort($vlans);

        $found = [];
        foreach ($vlans as $id => [$name, $tagged, $untagged]) {
            $untagged = array_values(array_unique($untagged));
            $tagged = array_values(array_unique(array_diff($tagged, $untagged)));
            sort($untagged);
            sort($tagged);
            $found[$id] = new Vlan($device, $id, Hardware::text($name), $tagged, $untagged);
        }

        return $found;
    }

    /**
     * With Junos, the numbers of VLANs in the standard MIBs can be its own rather than the IDs
     *
     * @return array<int, array{id: int, name: ?string, table: int}> By Junos' number. The table is that of its MAC addresses.
     */
    public static function juniper(Client $client): array
    {
        $vlans = [];
        foreach ($client->mibs()->juniperL2aldMib()->jnxL2aldVlanTable()->valid() as $number => $row) {
            // older versions leave out the table
            $vlans[$number] = ['id' => (int) $row->tag, 'name' => $row->name, 'table' => $row->fdbId ?? $number << 16];
        }

        // before ELS, which came with Junos 13.2 or so
        if ($vlans === []) {
            foreach ($client->mibs()->juniperVlanMib()->jnxExVlanTable()->valid() as $number => $row) {
                $vlans[$number] = ['id' => (int) $row->tag, 'name' => $row->name, 'table' => $number];
            }
        }

        return $vlans;
    }

    /**
     * @return array<int, array{?string, list<int>, list<int>}> The name, tagged and untagged ports by VLAN ID
     */
    private static function standard(Client $client, Discoverer $discoverer): array
    {
        $static = $client->mibs()->qBridgeMib()->dot1qVlanStaticTable();
        $ports = $discoverer->bridgePorts();
        $isJuniper = $discoverer->isFrom(Discoverer::JUNIPER);
        $juniper = $isJuniper ? $discoverer->juniperVlans() : [];

        $rows = [];
        foreach ($discoverer->vlanTable()->valid() as $row) {
            $rows[$row->index] = [$static->row($row->index)->staticName, $row->currentEgressPorts, $row->currentUntaggedPorts];
        }
        foreach ($static as $number => $row) {
            // some only have the current table for VLANs which are in use
            $rows[$number] ??= [$row->staticName, $row->staticEgressPorts, $row->staticUntaggedPorts];
        }

        $vlans = [];
        foreach ($rows as $number => [$name, $egress, $untagged]) {
            // the number is that of Junos if it also has that name for it. The name can also have the ID added to it.
            $theirs = $juniper[$number] ?? null;
            if ($theirs !== null && $theirs['id'] > 0 && ($name === null || str_starts_with($theirs['name'] ?? '', $name))) {
                $number = $theirs['id'];
            }

            // which it adds, as in peering+10
            if ($isJuniper && $name !== null && str_ends_with($name, "+$number")) {
                $name = substr($name, 0, -strlen("+$number"));
            }

            $vlans[$number] = [$name ?? $theirs['name'] ?? null, $ports->all(self::ports($egress, $isJuniper)), $ports->all(self::ports($untagged, $isJuniper))];
        }

        // those which Junos did not get from its config, or all of them with some versions, are only in its own MIB
        foreach ($juniper as $vlan) {
            if ($vlan['id'] > 0) {
                $vlans[$vlan['id']] ??= [$vlan['name'], [], []];
            }
        }

        return $vlans;
    }

    /**
     * @return list<int>
     */
    private static function ports(?string $ports, bool $isJuniper): array
    {
        // some versions of Junos have this as text, such as 513,514
        if ($isJuniper && preg_match('/^\d+(,\d+)*,?$/', $ports ?? '') === 1) {
            return array_map(intval(...), explode(',', trim((string) $ports, ',')));
        }

        return Bits::decode($ports, 1);
    }

    /**
     * @return array<int, array{?string, list<int>, list<int>}>
     */
    private static function cisco(Client $client, Discoverer $discoverer): array
    {
        $vlans = [];
        foreach ($discoverer->vtpVlanTable()->valid() as $row) {
            // 1002 to 1005 are for FDDI and token ring
            if ($row->type === VlanType::ethernet) {
                $vlans[$row->index] = [$row->name, [], []];
            }
        }
        if ($vlans === []) {
            return [];
        }

        foreach ($client->mibs()->ciscoVlanMembershipMib()->vmMembershipTable()->valid() as $ifIndex => $row) {
            if (isset($vlans[$row->vlan ?? 0])) {
                $vlans[$row->vlan][2][] = $ifIndex;
            }
        }

        foreach ($client->mibs()->ciscoVtpMib()->vlanTrunkPortTable()->valid() as $ifIndex => $row) {
            // the others are not trunks but have what they would have as one
            if ($row->vlanTrunkPortDynamicStatus !== VlanTrunkPortDynamicStatus::trunking) {
                continue;
            }

            $enabled = [
                ...Bits::decode($row->vlanTrunkPortVlansEnabled, 0),
                ...Bits::decode($row->vlanTrunkPortVlansEnabled2k, 1024),
                ...Bits::decode($row->vlanTrunkPortVlansEnabled3k, 2048),
                ...Bits::decode($row->vlanTrunkPortVlansEnabled4k, 3072),
            ];
            // which are often all of them, whether or not they exist
            foreach (array_intersect($enabled, array_keys($vlans)) as $id) {
                $vlans[$id][$id === $row->vlanTrunkPortNativeVlan ? 2 : 1][] = $ifIndex;
            }
        }

        return $vlans;
    }

    /**
     * @return array<int, array{?string, list<int>, list<int>}>
     */
    private static function extreme(Client $client, Discoverer $discoverer): array
    {
        $ids = $vlans = [];
        foreach ($discoverer->extremeVlanTable()->valid() as $number => $row) {
            if ($row->vlanId > 0) {
                $ids[$number] = $row->vlanId;
                $vlans[$row->vlanId] = [$row->descr, [], []];
            }
        }

        $names = $discoverer->names();
        foreach ($client->mibs()->extremeVlanMib()->extremeVlanOpaqueTable()->valid() as $row) {
            $id = $ids[$row->extremeVlanIfIndex] ?? null;
            if ($id === null) {
                continue;
            }

            foreach ([1 => $row->taggedPorts, 2 => $row->untaggedPorts] as $list => $ports) {
                foreach (Bits::decode($ports, 1) as $port) {
                    // ports are 1:5, etc. except on those which cannot be stacked. The first can be numbered from zero or one.
                    $ifIndex = $names[max(1, $row->extremeSlotNumber) . ":$port"] ?? $names[$port] ?? null;
                    if ($ifIndex !== null) {
                        $vlans[$id][$list][] = $ifIndex;
                    }
                }
            }
        }

        return $vlans;
    }

    /**
     * @return array<int, array{?string, list<int>, list<int>}>
     */
    private static function huawei(Client $client): array
    {
        $vlans = [];
        foreach ($client->mibs()->huaweiL2vlanMib()->hwL2VlanMIBTable()->valid() as $row) {
            $vlans[$row->index] = [Hardware::text($row->name) ?? $row->descr, [], []];
        }
        if ($vlans === []) {
            return [];
        }

        $mib = $client->mibs()->huaweiL2ifMib();
        $trunks = $mib->hwL2IfTrunkPortTable();
        $hybrids = $mib->hwL2IfHybridPortTable();
        foreach ($mib->hwL2IfTable()->valid() as $port => $row) {
            if (($row->portIfIndex ?? 0) === 0) {
                continue;
            }

            $trunk = $trunks->row($port);
            $hybrid = $hybrids->row($port);
            $tagged = match ($row->portType) {
                HwL2IfPortType::trunk => [...Bits::decode($trunk->allowPassVlanListLow, 0), ...Bits::decode($trunk->allowPassVlanListHigh, 2048)],
                HwL2IfPortType::hybrid => [...Bits::decode($hybrid->taggedVlanListLow, 0), ...Bits::decode($hybrid->taggedVlanListHigh, 2048)],
                default => [],
            };
            $untagged = match ($row->portType) {
                // it is only in its own VLAN if that is also allowed
                HwL2IfPortType::trunk => array_intersect($tagged, [$row->pvid]),
                HwL2IfPortType::hybrid => [...Bits::decode($hybrid->unTaggedVlanListLow, 0), ...Bits::decode($hybrid->unTaggedVlanListHigh, 2048)],
                HwL2IfPortType::access => [$row->pvid],
                default => [],
            };

            foreach ([1 => $tagged, 2 => $untagged] as $list => $ids) {
                foreach (array_intersect($ids, array_keys($vlans)) as $id) {
                    $vlans[$id][$list][] = $row->portIfIndex;
                }
            }
        }

        return $vlans;
    }

    /**
     * SR OS does not have VLANs as such, just the tags which services use on each port. The name is that of the service, if there is
     * just one.
     *
     * @return array<int, array{?string, list<int>, list<int>}>
     */
    private static function nokia(Client $client): array
    {
        $vlans = $of = [];
        foreach ($client->mibs()->timetraSapMib()->sapBaseInfoTable()->valid() as $row) {
            $tag = self::nokiaTag($row->encapValue);
            if ($tag !== null) {
                $vlans[$tag] ??= [null, [], []];
                $vlans[$tag][1][] = $row->portId;
                $of[$tag][$row->svcId] = true;
            }
        }

        $services = $client->mibs()->timetraServMib()->svcBaseInfoTable();
        foreach ($of as $tag => $ids) {
            if (count($ids) === 1) {
                $service = $services->row(array_key_first($ids));
                $vlans[$tag][0] = Hardware::text($service->name) ?? $service->description;
            }
        }

        return $vlans;
    }

    /**
     * @param int|null $encapsulation With two tags, the outer one is in the lower half. The top bits of each have other uses.
     * @return int|null Null if there is no tag, or if it is any tag
     */
    public static function nokiaTag(?int $encapsulation): ?int
    {
        $tag = ($encapsulation ?? 0) & 0xFFF;

        return $tag === 0 || $tag === 0xFFF ? null : $tag;
    }
}
