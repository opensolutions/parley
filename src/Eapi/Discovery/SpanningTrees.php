<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Discovery;

use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\SpanningTree;
use OpenSolutions\Parley\Network\StpInstance;
use OpenSolutions\Parley\Network\StpPort;
use OpenSolutions\Parley\Network\StpProtocol;
use OpenSolutions\Parley\Network\StpRole;
use OpenSolutions\Parley\Network\StpState;

/**
 * @internal
 */
final class SpanningTrees
{
    /**
     * Null if no port uses it
     */
    public static function find(Commands $commands, Discoverer $discoverer, Device $device): ?SpanningTree
    {
        $roots = $commands->run('show spanning-tree root detail')['instances'] ?? [];

        $instances = [];
        $main = null;
        foreach ($commands->run('show spanning-tree')['spanningTreeInstances'] ?? [] as $name => $output) {
            // as in MST0, VL10 or, with RSTP, just RST0
            $id = (int) preg_replace('/\D+/', '', $name);
            $ports = [];
            $rootPort = null;
            foreach ($output['interfaces'] ?? [] as $port => $values) {
                $interface = $device->linked($discoverer->ifIndex($port) ?? 0);
                if ($interface !== null) {
                    $role = StpRole::tryFrom($values['role'] ?? '') ?? (($values['role'] ?? '') === 'backup' ? StpRole::Backup : null);
                    $ports[$interface->ifIndex] = new StpPort($interface, $role, self::state($values['state'] ?? ''), $values['cost'] ?? null);
                    $rootPort = $role === StpRole::Root ? $interface : $rootPort;
                }
            }
            if ($ports === []) {
                continue;
            }

            $bridge = isset($output['bridge']['macAddress']) ? Discoverer::mac($output['bridge']['macAddress']) : null;
            $rootBridge = $output['rootBridge'] ?? $roots[$name]['rootBridge'] ?? [];
            $root = isset($rootBridge['macAddress']) ? Discoverer::mac($rootBridge['macAddress']) : null;
            $isRoot = $root === null ? null : $root === $bridge;

            $instances[$id] = new StpInstance(
                $id,
                str_starts_with($name, 'VL') ? [$id] : null,
                $ports,
                $isRoot,
                $root,
                self::priority($rootBridge),
                $isRoot === true ? 0 : null,
                $rootPort,
            );
            $main ??= [$instances[$id], $output['protocol'] ?? '', $bridge, self::priority($output['bridge'] ?? [])];
        }

        if ($main === null) {
            return null;
        }
        [$first, $protocol, $bridge, $priority] = $main;

        return new SpanningTree(
            match ($protocol) {
                'mstp' => StpProtocol::Mstp,
                'rstp' => StpProtocol::Rstp,
                'rapidPvst', 'rapid-pvst' => StpProtocol::RapidPvst,
                'stp' => StpProtocol::Stp,
                default => null,
            },
            $bridge,
            $priority,
            $first->root,
            $first->rootPriority,
            $first->rootCost,
            $first->rootPort,
            null,
            null,
            $instances,
        );
    }

    /**
     * The number of the VLAN or instance is part of it
     *
     * @param array<string, mixed> $bridge
     */
    private static function priority(array $bridge): ?int
    {
        return isset($bridge['priority']) ? $bridge['priority'] + ($bridge['systemIdExtension'] ?? 0) : null;
    }

    private static function state(string $state): ?StpState
    {
        return $state === 'discarding' ? StpState::Blocking : StpState::tryFrom($state);
    }
}
