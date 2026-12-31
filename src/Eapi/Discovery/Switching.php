<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Discovery;

use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\MacTableEntry;
use OpenSolutions\Parley\Network\Vlan;

/**
 * VLANs and MAC addresses
 *
 * @internal
 */
final class Switching
{
    /**
     * @return array<int, Vlan> By VLAN ID
     */
    public static function vlans(Commands $commands, Discoverer $discoverer, Device $device): array
    {
        $ports = $commands->run('show interfaces switchport')['switchports'] ?? [];

        $vlans = [];
        foreach ($commands->run('show vlan')['vlans'] ?? [] as $id => $vlan) {
            $id = (int) $id;
            $tagged = $untagged = [];
            foreach (array_keys($vlan['interfaces'] ?? []) as $name) {
                // this can also have the CPU, etc.
                $ifIndex = $discoverer->ifIndex($name);
                if ($ifIndex === null) {
                    continue;
                }

                $port = $ports[$name]['switchportInfo'] ?? null;
                $isTagged = match (true) {
                    // it is a tunnel, and so always has the number
                    $port === null => str_starts_with($name, 'Vx'),
                    str_contains($port['mode'] ?? '', 'trunk') => $id !== ($port['trunkingNativeVlanId'] ?? null),
                    default => false,
                };
                if ($isTagged) {
                    $tagged[] = $ifIndex;
                } else {
                    $untagged[] = $ifIndex;
                }
            }
            sort($tagged);
            sort($untagged);
            $vlans[$id] = new Vlan($device, $id, $vlan['name'] ?? null, $tagged, $untagged);
        }
        ksort($vlans);

        return $vlans;
    }

    /**
     * @return list<MacTableEntry>
     */
    public static function macTable(Commands $commands, Discoverer $discoverer, Device $device): array
    {
        $entries = [];
        foreach ($commands->run('show mac address-table')['unicastTable']['tableEntries'] ?? [] as $entry) {
            $ifIndex = $discoverer->ifIndex($entry['interface'] ?? '');
            $entries[] = new MacTableEntry(
                Discoverer::mac($entry['macAddress']),
                $entry['vlanId'] ?? null,
                $ifIndex === null ? null : $device->linked($ifIndex),
                stripos($entry['entryType'] ?? '', 'static') !== false,
            );
        }

        return $entries;
    }
}
