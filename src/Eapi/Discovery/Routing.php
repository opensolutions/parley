<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Discovery;

use OpenSolutions\Parley\Network\ArpEntry;
use OpenSolutions\Parley\Network\Bgp;
use OpenSolutions\Parley\Network\BgpPrefixes;
use OpenSolutions\Parley\Network\BgpSession;
use OpenSolutions\Parley\Network\BgpState;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\IpAddress;

/**
 * IP addresses, ARP and BGP
 *
 * @internal
 */
final class Routing
{
    /** The command for each address family */
    private const array BGP = [
        'ipv4 unicast' => 'show ip bgp summary vrf all',
        'ipv6 unicast' => 'show ipv6 bgp summary vrf all',
        'l2vpn evpn' => 'show bgp evpn summary',
    ];

    /**
     * @param array<string, array<string, mixed>> $interfaces By name
     * @return array<int, list<IpAddress>> By ifIndex
     */
    public static function addresses(Commands $commands, Discoverer $discoverer, array $interfaces): array
    {
        $found = [];
        foreach ($interfaces as $name => $interface) {
            foreach ($interface['interfaceAddress'] ?? [] as $addresses) {
                foreach ([$addresses['primaryIp'] ?? [], ...$addresses['secondaryIpsOrderedList'] ?? [], $addresses['virtualIp'] ?? []] as $ip) {
                    if (!in_array($ip['address'] ?? '', ['', '0.0.0.0'], true)) {
                        $found[$discoverer->ifIndex($name)][$ip['address']] = new IpAddress($ip['address'], $ip['maskLen'] ?? null);
                    }
                }
            }
        }

        foreach ($commands->run('show ipv6 interface')['interfaces'] ?? [] as $name => $interface) {
            $ifIndex = $discoverer->ifIndex($name);
            foreach ($ifIndex === null ? [] : [...$interface['addresses'] ?? [], $interface['linkLocal'] ?? []] as $ip) {
                if (($ip['address'] ?? '') !== '') {
                    $length = explode('/', $ip['subnet'] ?? '')[1] ?? null;
                    $found[$ifIndex][$ip['address']] = new IpAddress($ip['address'], $length === null ? null : (int) $length);
                }
            }
        }

        return array_map(array_values(...), $found);
    }

    /**
     * @return list<ArpEntry>
     */
    public static function arp(Commands $commands, Discoverer $discoverer, Device $device): array
    {
        $entries = [];
        foreach (['show ip arp vrf all' => 'ipV4Neighbors', 'show ipv6 neighbors vrf all' => 'ipV6Neighbors'] as $command => $key) {
            foreach ($commands->run($command)['vrfs'] ?? [] as $vrf) {
                foreach ($vrf[$key] ?? [] as $entry) {
                    // for a VLAN this also has the port, as in: Vlan10, Ethernet1
                    $ifIndex = $discoverer->ifIndex(explode(',', $entry['interface'] ?? '')[0]);
                    $entries[] = new ArpEntry(
                        $entry['address'],
                        Discoverer::mac($entry['hwAddress']),
                        $ifIndex === null ? null : $device->linked($ifIndex),
                        // only what it has learned has an age
                        !isset($entry['age']),
                    );
                }
            }
        }

        return $entries;
    }

    public static function bgp(Commands $commands): ?Bgp
    {
        $as = $routerId = null;
        $peers = $prefixes = [];
        foreach (self::BGP as $family => $command) {
            foreach ($commands->run($command)['vrfs'] ?? [] as $vrf => $output) {
                if ($vrf === 'default') {
                    $as ??= self::as($output['asn'] ?? null);
                    $routerId ??= $output['routerId'] ?? null;
                }
                foreach ($output['peers'] ?? [] as $address => $peer) {
                    $key = $vrf === 'default' ? $address : "$address $vrf";
                    $peers[$key] ??= [(string) $address, $vrf === 'default' ? null : $vrf, $peer, self::as($output['asn'] ?? null)];
                    $prefixes[$key][$family] = new BgpPrefixes(
                        $peer['prefixReceived'] ?? null,
                        $peer['prefixAccepted'] ?? null,
                        $peer['prefixAdvertised'] ?? null,
                    );
                }
            }
        }

        if ($as === null && $peers === []) {
            return null;
        }

        $sessions = [];
        foreach ($peers as $key => [$address, $instance, $peer, $localAs]) {
            $state = BgpState::tryFrom(strtolower($peer['peerState'] ?? ''));
            $sessions[$key] = new BgpSession(
                $address,
                self::as($peer['asn'] ?? null),
                null,
                null,
                $localAs,
                ($peer['description'] ?? '') ?: null,
                $state,
                ($peer['peerStateIdleReason'] ?? '') !== 'Admin',
                isset($peer['upDownTime']) ? max(0, (int) (microtime(true) - $peer['upDownTime'])) : null,
                $prefixes[$key],
                null,
                null,
                null,
                $instance,
            );
        }

        return new Bgp($as, $routerId, $sessions);
    }

    /**
     * A large one can be as in 1.10, which is 65546
     */
    private static function as(int|string|null $as): ?int
    {
        if ($as === null || $as === '') {
            return null;
        }
        [$high, $low] = str_contains((string) $as, '.') ? explode('.', (string) $as) : [0, $as];

        return (int) $high * 65536 + (int) $low;
    }
}
