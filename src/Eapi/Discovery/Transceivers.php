<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Discovery;

use OpenSolutions\Parley\Network\Lane;
use OpenSolutions\Parley\Network\Reading;
use OpenSolutions\Parley\Network\Transceiver;

/**
 * @internal
 */
final class Transceivers
{
    /**
     * @param array<string, int> $names
     * @return array<int, Transceiver> By ifIndex
     */
    public static function find(Commands $commands, array $names): array
    {
        $inventory = $commands->run('show inventory')['xcvrSlots'] ?? [];

        // there is one of these for each lane, whether or not that is an interface. For example, Ethernet1/2 when Ethernet1/1 is 100G.
        $lanes = $commands->run('show interfaces transceiver detail')['interfaces'] ?? [];
        uksort($lanes, strnatcmp(...));

        $interfaces = [];
        $current = null;
        foreach ($lanes as $name => $lane) {
            // empty slots are empty here too
            if ($lane === []) {
                continue;
            }
            if (isset($names[$name])) {
                $current = [$name, $lane['slot'] ?? $name];
            }
            if ($current !== null && $current[1] === ($lane['slot'] ?? $name)) {
                $interfaces[$current[0]][] = $lane;
            }
        }

        $found = [];
        foreach ($interfaces as $name => $lanes) {
            $module = $inventory[str_replace('Ethernet', '', $lanes[0]['slot'] ?? $name)] ?? [];
            $found[$names[$name]] = new Transceiver(
                self::reading($lanes[0], 'temperature', 'C'),
                self::reading($lanes[0], 'voltage', 'V'),
                self::lanes($lanes),
                trim($module['mfgName'] ?? '') ?: null,
                trim($module['modelName'] ?? '') ?: null,
                trim($lanes[0]['vendorSn'] ?? $module['serialNum'] ?? '') ?: null,
            );
        }

        return $found;
    }

    /**
     * @param list<array<string, mixed>> $lanes
     * @return list<Lane>
     */
    private static function lanes(array $lanes): array
    {
        $found = [];
        foreach ($lanes as $lane) {
            $rx = self::reading($lane, 'rxPower', 'dBm');
            $tx = self::reading($lane, 'txPower', 'dBm');
            $bias = self::reading($lane, 'txBias', 'mA');
            if ($rx !== null || $tx !== null || $bias !== null) {
                $found[] = new Lane(count($found) + 1, $rx, $tx, $bias);
            }
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $lane
     */
    private static function reading(array $lane, string $name, string $unit): ?Reading
    {
        if (!is_numeric($lane[$name] ?? null)) {
            return null;
        }
        $limits = $lane['details'][$name] ?? [];
        $value = round((float) $lane[$name], 2);

        return new Reading(
            $unit === 'dBm' ? max(Reading::NO_LIGHT, $value) : $value,
            $unit,
            ...array_map(
                fn (string $limit) => isset($limits[$limit]) ? round((float) $limits[$limit], 2) : null,
                ['lowAlarm', 'lowWarn', 'highWarn', 'highAlarm'],
            ),
        );
    }
}
