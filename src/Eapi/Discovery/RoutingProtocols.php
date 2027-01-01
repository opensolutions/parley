<?php

declare(strict_types=1);

namespace Parley\Eapi\Discovery;

use Parley\Network\BfdSession;
use Parley\Network\BfdState;
use Parley\Network\Device;
use Parley\Network\Isis;
use Parley\Network\IsisAdjacency;
use Parley\Network\IsisAdjacencyCollection;
use Parley\Network\IsisState;
use Parley\Network\Ospf;
use Parley\Network\OspfNeighbour;
use Parley\Network\OspfNeighbourCollection;
use Parley\Network\OspfState;
use Parley\Network\RouteCount;
use Parley\Network\VirtualRouter;
use Parley\Network\VirtualRouterState;

/**
 * OSPF, IS-IS, BFD and VRRP, and how many routes there are. For BGP see Routing.
 *
 * @internal
 */
final class RoutingProtocols
{
    /** The command for each version */
    private const array OSPF = [2 => 'show ip ospf neighbor', 3 => 'show ospfv3 neighbor'];

    private const array DIAGNOSTICS = [
        'diagCtrlTimeout' => 'Control Detection Time Expired',
        'diagEchoFail' => 'Echo Function Failed',
        'diagNeighDown' => 'Neighbour Signalled Session Down',
        'diagForwardingReset' => 'Forwarding Plane Reset',
        'diagPathDown' => 'Path Down',
        'diagConcatPathDown' => 'Concatenated Path Down',
        'diagAdminDown' => 'Administratively Down',
        'diagRevConcatPathDown' => 'Reverse Concatenated Path Down',
    ];

    public static function ospf(Commands $commands, Discoverer $discoverer, Device $device): ?Ospf
    {
        $neighbours = [];
        $routerId = null;
        foreach (self::OSPF as $version => $command) {
            foreach ($commands->run($command)['vrfs'] ?? [] as $vrf => $output) {
                foreach (self::entries($output, 'ospfNeighborEntries') as $entry) {
                    $ifIndex = $discoverer->ifIndex($entry['interfaceName'] ?? '');
                    $neighbours[] = new OspfNeighbour(
                        $entry['routerId'] ?? '',
                        $entry['interfaceAddress'] ?? null,
                        $version,
                        self::ospfState($entry['adjacencyState'] ?? ''),
                        $ifIndex === null ? null : $device->linked($ifIndex),
                        $entry['details']['areaId'] ?? null,
                        $entry['priority'] ?? null,
                        $entry['details']['numberOfStateChanges'] ?? null,
                        $vrf === 'default' ? null : (string) $vrf,
                    );
                }
            }
        }

        $isConfigured = false;
        foreach ($commands->run('show ip ospf')['vrfs']['default']['instList'] ?? [] as $instance) {
            $isConfigured = true;
            $routerId ??= $instance['routerId'] ?? null;
        }

        return $neighbours === [] && !$isConfigured ? null : new Ospf($routerId, new OspfNeighbourCollection($neighbours));
    }

    public static function isis(Commands $commands, Discoverer $discoverer, Device $device): ?Isis
    {
        $systemId = null;
        $isConfigured = false;
        $adjacencies = [];
        foreach ($commands->run('show isis neighbors')['vrfs'] ?? [] as $vrf => $output) {
            foreach ($output['isisInstances'] ?? [] as $instance) {
                $isConfigured = true;
                foreach ($instance['neighbors'] ?? [] as $id => $neighbour) {
                    foreach ($neighbour['adjacencies'] ?? [] as $adjacency) {
                        $ifIndex = $discoverer->ifIndex($adjacency['interfaceName'] ?? '');
                        $details = $adjacency['details'] ?? [];
                        $changed = $details['stateChanged'] ?? null;
                        $adjacencies[] = new IsisAdjacency(
                            (string) $id,
                            ($adjacency['hostname'] ?? '') ?: null,
                            self::isisState($adjacency['state'] ?? ''),
                            self::levels($adjacency['level'] ?? ''),
                            $ifIndex === null ? null : $device->linked($ifIndex),
                            array_values(array_filter([$details['ip4Address'] ?? null, $details['ip6Address'] ?? null], fn ($ip) => !in_array($ip, [null, '', '0.0.0.0', '::'], true))),
                            ($adjacency['state'] ?? '') === 'up' ? self::time($changed) : null,
                            $vrf === 'default' ? null : (string) $vrf,
                        );
                    }
                }
            }
        }

        foreach ($commands->run('show isis summary')['vrfs']['default']['isisInstances'] ?? [] as $instance) {
            $isConfigured = true;
            $systemId ??= $instance['systemId'] ?? null;
        }

        return $isConfigured ? new Isis($systemId, new IsisAdjacencyCollection($adjacencies)) : null;
    }

    /**
     * @return list<BfdSession>
     */
    public static function bfd(Commands $commands, Discoverer $discoverer, Device $device): array
    {
        $sessions = [];
        foreach ($commands->run('show bfd peers')['vrfs'] ?? [] as $vrf => $output) {
            foreach ([...$output['ipv4Neighbors'] ?? [], ...$output['ipv6Neighbors'] ?? []] as $address => $neighbour) {
                foreach (self::bfdPeers($neighbour) as [$interface, $local, $peer]) {
                    $ifIndex = $discoverer->ifIndex(($peer['l3intf'] ?? '') ?: $interface);
                    $state = match (strtolower($peer['status'] ?? '')) {
                        'up' => BfdState::Up,
                        'down' => BfdState::Down,
                        'init' => BfdState::Init,
                        'admindown' => BfdState::AdminDown,
                        default => null,
                    };
                    $sessions[] = new BfdSession(
                        (string) $address,
                        $local,
                        $state,
                        $ifIndex === null ? null : $device->linked($ifIndex),
                        $state === BfdState::Up ? self::time($peer['lastUp'] ?? null) : null,
                        self::DIAGNOSTICS[$peer['lastDiag'] ?? ''] ?? null,
                        $vrf === 'default' ? null : (string) $vrf,
                    );
                }
            }
        }

        return $sessions;
    }

    /**
     * Newer versions have these by interface, then type and then our own address. Others only have the interface.
     *
     * @param array<string, mixed> $neighbour
     * @return list<array{string, string|null, array<string, mixed>}> The interface, our address, and the rest
     */
    private static function bfdPeers(array $neighbour): array
    {
        $peers = [];
        foreach ($neighbour['peers'] ?? [] as $interface => $peer) {
            foreach ($peer['types'] ?? [] as $type) {
                foreach ($type['peerStats'] ?? [] as $local => $stats) {
                    $peers[] = [(string) $interface, $local === '' ? null : (string) $local, $stats];
                }
            }
        }
        foreach ($neighbour['peerStats'] ?? [] as $interface => $stats) {
            $peers[] = [(string) $interface, null, $stats];
        }

        return $peers;
    }

    /**
     * @return list<VirtualRouter>
     */
    public static function virtualRouters(Commands $commands, Discoverer $discoverer, Device $device): array
    {
        $routers = [];
        foreach ($commands->run('show vrrp')['virtualRouters'] ?? [] as $router) {
            $ifIndex = $discoverer->ifIndex($router['interface'] ?? '');
            $vrf = $router['vrfName'] ?? 'default';
            $routers[] = new VirtualRouter(
                (int) ($router['groupId'] ?? 0),
                'VRRP',
                match ($router['state'] ?? '') {
                    'master' => VirtualRouterState::Active,
                    'backup' => VirtualRouterState::Backup,
                    'initialize', 'stopped' => VirtualRouterState::Down,
                    default => null,
                },
                self::addresses([$router['virtualIp'] ?? null, $router['virtualIpv6'] ?? null, ...$router['virtualIpSecondary'] ?? []]),
                $ifIndex === null ? null : $device->linked($ifIndex),
                $router['priority'] ?? null,
                self::addresses([$router['masterAddr'] ?? null])[0] ?? null,
                $vrf === 'default' ? null : $vrf,
            );
        }

        return $routers;
    }

    /** As with SNMP, these are those of the default VRF */
    public static function routes(Commands $commands): ?RouteCount
    {
        $ipv4 = $commands->run('show ip route summary')['vrfs']['default']['totalRoutes'] ?? null;
        $output = $commands->run('show ipv6 route summary');
        $ipv6 = $output['vrfs']['default']['totalRoutes'] ?? $output['totalRoutes'] ?? null;

        return $ipv4 === null && $ipv6 === null ? null : new RouteCount(($ipv4 ?? 0) + ($ipv6 ?? 0), $ipv4, $ipv6);
    }

    /**
     * Those of each instance, which OSPFv3 also has for each address family
     *
     * @param array<array-key, mixed> $output
     * @return list<array<string, mixed>>
     */
    private static function entries(array $output, string $key): array
    {
        $entries = array_values($output[$key] ?? []);
        foreach ($output as $name => $value) {
            if ($name !== $key && is_array($value)) {
                $entries = [...$entries, ...self::entries($value, $key)];
            }
        }

        return $entries;
    }

    private static function ospfState(string $state): ?OspfState
    {
        return match (strtolower($state)) {
            'down' => OspfState::Down,
            'attempt' => OspfState::Attempt,
            'init' => OspfState::Init,
            '2ways', '2way', '2-way', 'twoway' => OspfState::TwoWay,
            'exchstart', 'exstart', 'exchangestart' => OspfState::ExchangeStart,
            'exchange' => OspfState::Exchange,
            'loading' => OspfState::Loading,
            'full' => OspfState::Full,
            default => null,
        };
    }

    private static function isisState(string $state): ?IsisState
    {
        return match (strtolower($state)) {
            'up' => IsisState::Up,
            'down' => IsisState::Down,
            'init', 'initializing' => IsisState::Initialising,
            default => null,
        };
    }

    /**
     * @param string $level As in level-2 or level-1-2
     * @return list<int>
     */
    private static function levels(string $level): array
    {
        preg_match_all('/[12]/', $level, $m);

        return array_map(intval(...), $m[0]);
    }

    /**
     * @param list<string|null> $addresses
     * @return list<string>
     */
    private static function addresses(array $addresses): array
    {
        return array_values(array_filter($addresses, fn (mixed $ip) => is_string($ip) && !in_array($ip, ['', '0.0.0.0', '::', '0::0'], true)));
    }

    /** From a Unix time */
    private static function time(int|float|null $time): ?\DateTimeImmutable
    {
        return $time === null || $time <= 0
            ? null
            : new \DateTimeImmutable('@' . (int) $time)->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
