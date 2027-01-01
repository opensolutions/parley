<?php

declare(strict_types=1);

namespace Parley\Eapi\Discovery;

use Parley\Network\Lacp;
use Parley\Network\LacpState;

/**
 * Finds link aggregation groups
 *
 * @internal
 */
final class Lags
{
    /**
     * @return array<int, list<int>> The members of each LAG, all by ifIndex. LAGs can be empty.
     */
    public static function members(Commands $commands, Discoverer $discoverer): array
    {
        $lags = [];
        foreach ($discoverer->names() as $name => $ifIndex) {
            if (preg_match('/^Port-Channel\d+$/', $name) === 1) {
                $lags[$ifIndex] = self::ports($commands, $discoverer, $name, 'activePorts');
            }
        }
        ksort($lags);

        return $lags;
    }

    /**
     * @return array<int, int|null> Ports which are configured to be in a LAG but are not, and the LAG, all by ifIndex
     */
    public static function unattached(Commands $commands, Discoverer $discoverer): array
    {
        $ports = [];
        foreach (array_keys(self::output($commands)) as $name) {
            $ports += array_fill_keys(self::ports($commands, $discoverer, $name, 'inactivePorts'), $discoverer->ifIndex($name));
        }

        return $ports;
    }

    /**
     * @return array<int, Lacp> By ifIndex
     */
    public static function lacp(Commands $commands, Discoverer $discoverer): array
    {
        $counters = $commands->run('show lacp counters');

        $found = [];
        foreach ($commands->run('show lacp interface')['portChannels'] ?? [] as $lag => $output) {
            foreach ($output['interfaces'] ?? [] as $name => $port) {
                $ifIndex = $discoverer->ifIndex($name);
                if ($ifIndex === null || !isset($port['actorPortState'])) {
                    continue;
                }

                // this is the priority, then the MAC address, and is all zeros if there is no answer
                $partner = preg_match('/([0-9a-f]{2}[-:.]?){5}[0-9a-f]{2}$/i', $port['partnerSysId'] ?? '', $m) === 1 ? Discoverer::mac($m[0]) : null;
                $hasPartner = $partner !== null && $partner !== '00:00:00:00:00:00';
                $count = $counters['portChannels'][$lag]['interfaces'][$name] ?? [];

                $found[$ifIndex] = new Lacp(
                    self::state($port['actorPortState']),
                    self::state($port['partnerPortState'] ?? []),
                    $hasPartner ? $partner : null,
                    $hasPartner && isset($port['partnerOperKey']) ? intval($port['partnerOperKey'], 0) : null,
                    $hasPartner ? $port['partnerPortId'] ?? null : null,
                    $count['lacpdusRxCount'] ?? null,
                    $count['lacpdusTxCount'] ?? null,
                );
            }
        }

        return $found;
    }

    /**
     * @param array<string, bool> $state
     */
    private static function state(array $state): LacpState
    {
        return new LacpState(
            $state['activity'] ?? false,
            $state['timeout'] ?? false,
            $state['synchronization'] ?? false,
            $state['collecting'] ?? false,
            $state['distributing'] ?? false,
            $state['defaulted'] ?? false,
            $state['expired'] ?? false,
        );
    }

    /**
     * @return list<int>
     */
    private static function ports(Commands $commands, Discoverer $discoverer, string $lag, string $type): array
    {
        $ports = array_map($discoverer->ifIndex(...), array_keys(self::output($commands)[$lag][$type] ?? []));
        // the other switch of an MLAG has its ports here too, as in PeerEthernet1
        $ports = array_values(array_filter($ports, fn (?int $ifIndex) => $ifIndex !== null));
        sort($ports);

        return $ports;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function output(Commands $commands): array
    {
        return $commands->run('show port-channel detailed')['portChannels'] ?? [];
    }
}
