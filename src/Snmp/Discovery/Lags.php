<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Lacp;
use Parley\Network\LacpState;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\IANAifTypeMib\IANAifType;
use Parley\Snmp\Mib\Ieee8023LagMib\LacpState as MibLacpState;
use Parley\Snmp\Type\RowStatus;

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
    public static function find(Client $client, Discoverer $discoverer): array
    {
        $empty = [];
        foreach ($discoverer->ifTable() as $ifIndex => $interface) {
            if ($interface->type === IANAifType::ieee8023adLag) {
                $empty[$ifIndex] = [];
            }
        }

        // LACP first. The others then add any LAGs which that does not have, such as static ones.
        $lags = self::fromLacp($client)
            + array_intersect_key(self::stack($client), $empty)
            + self::fromVendor($client, $discoverer->objectId())
            + $empty;

        // with Junos, units of a LAG can also have the type of a LAG. For example, ae2.32767.
        $parents = $discoverer->parents();
        $lags = array_filter($lags, fn (int $lag) => !isset($parents[$lag]), ARRAY_FILTER_USE_KEY);
        ksort($lags);

        return array_map(function (array $members) use ($parents): array {
            // and its members are units of ports rather than the ports. For example, xe-0/0/15.0.
            $members = array_unique(array_map(fn (int $member) => $parents[$member] ?? $member, $members));
            sort($members);

            return $members;
        }, $lags);
    }

    /**
     * @param array<int, int> $parents What each subinterface is part of, all by ifIndex
     * @return array<int, int|null> Ports which are configured to be in a LAG but are not, and the LAG if we can tell, all by ifIndex
     */
    public static function unattached(Client $client, array $parents): array
    {
        $ports = [];
        $byKey = null;
        foreach ($client->mibs()->ieee8023LagMib()->dot3adAggPortTable() as $port) {
            if ($port->aggregateOrIndividual !== true || $port->attachedAggID !== 0) {
                continue;
            }
            // what it has chosen, or otherwise the only LAG with the same key
            $lag = $port->selectedAggID > 0 ? $port->selectedAggID : null;
            if ($lag === null && $port->actorAdminKey > 0) {
                $byKey ??= self::byKey($client);
                $lag = count($byKey[$port->actorAdminKey] ?? []) === 1 ? $byKey[$port->actorAdminKey][0] : null;
            }

            // with Junos these are units of the port
            $ports[$parents[$port->index] ?? $port->index] = $lag === $port->index ? null : $lag;
        }

        return $ports;
    }

    /**
     * @return array<int, list<int>> The ifIndex of each LAG, by the key which its ports have too
     */
    private static function byKey(Client $client): array
    {
        $lags = [];
        foreach ($client->mibs()->ieee8023LagMib()->dot3adAggTable() as $lag) {
            if ($lag->actorAdminKey !== null) {
                $lags[$lag->actorAdminKey][] = $lag->index;
            }
        }

        return $lags;
    }

    /**
     * @param array<int, int> $parents What each subinterface is part of, all by ifIndex
     * @return array<int, Lacp> Ports which are in a LAG that uses this, or should be, by ifIndex
     */
    public static function lacp(Client $client, array $parents): array
    {
        $mib = $client->mibs()->ieee8023LagMib();
        $statistics = $mib->dot3adAggPortStatsTable();

        $found = [];
        foreach ($mib->dot3adAggPortTable() as $port) {
            // with Junos these are units of the port, each of which says the same
            $ifIndex = $parents[$port->index] ?? $port->index;

            // static LAGs can be here too but do not have a state, and ports which are not in a LAG can have one to themselves
            if (
                isset($found[$ifIndex]) || $port->aggregateOrIndividual !== true || $port->attachedAggID === $port->index
                || ($port->actorOperState ?? []) === []
            ) {
                continue;
            }

            $partner = (string) $port->partnerOperSystemID;
            $hasPartner = !in_array($partner, ['', '00:00:00:00:00:00'], true);
            $counts = $statistics->row($port->index);
            $found[$ifIndex] = new Lacp(
                self::lacpState($port->actorOperState),
                self::lacpState($port->partnerOperState ?? []),
                $hasPartner ? $partner : null,
                $hasPartner ? $port->partnerOperKey : null,
                $hasPartner ? $port->partnerOperPort : null,
                $counts->lacpdUsRx,
                $counts->lacpdUsTx,
            );
        }

        return $found;
    }

    /**
     * @param list<MibLacpState> $bits
     */
    private static function lacpState(array $bits): LacpState
    {
        $has = fn (MibLacpState $bit) => in_array($bit, $bits, true);

        return new LacpState(
            $has(MibLacpState::lacpActivity),
            $has(MibLacpState::lacpTimeout),
            $has(MibLacpState::synchronization),
            $has(MibLacpState::collecting),
            $has(MibLacpState::distributing),
            $has(MibLacpState::defaulted),
            $has(MibLacpState::expired),
        );
    }

    /**
     * @return array<int, list<int>> The members of each LAG, all by ifIndex
     */
    private static function fromLacp(Client $client): array
    {
        $members = [];
        foreach ($client->mibs()->ieee8023LagMib()->dot3adAggPortTable() as $port) {
            $lag = $port->attachedAggID;

            // zero is not attached. A port which is not in a LAG can also have an aggregator to itself.
            if ($lag !== null && $lag !== 0 && $lag !== $port->index && $port->aggregateOrIndividual !== false) {
                $members[$lag][] = $port->index;
            }
        }

        return $members;
    }

    /**
     * The interface stack is which interfaces run on top of which others, and so also has VLANs, tunnels, etc.
     *
     * @return array<int, list<int>> The interfaces directly below each one, all by ifIndex
     */
    private static function stack(Client $client): array
    {
        $stack = [];
        foreach ($client->mibs()->ifMib()->ifStackTable() as $layers) {
            // zero is the top or bottom of the stack
            if ($layers->higherLayer !== 0 && $layers->lowerLayer !== 0 && $layers->status === RowStatus::active) {
                $stack[$layers->higherLayer][] = $layers->lowerLayer;
            }
        }

        return $stack;
    }

    /**
     * For devices which do not support either of the standard ways
     *
     * @return array<int, list<int>> The members of each LAG, all by ifIndex
     */
    private static function fromVendor(Client $client, string $objectId): array
    {
        return match (true) {
            str_starts_with($objectId, Discoverer::EXTREME) => self::fromExtreme($client),
            str_starts_with($objectId, Discoverer::CISCO) => self::fromPagp($client),
            default => [],
        };
    }

    /**
     * Cisco's own protocol. This also has static LAGs.
     *
     * @return array<int, list<int>> The members of each LAG, all by ifIndex
     */
    private static function fromPagp(Client $client): array
    {
        $members = [];
        foreach ($client->mibs()->ciscoPagpMib()->pagpEtherChannelTable() as $port => $row) {
            // a port which is not in a LAG is in a group of its own or, if it is down, in none
            if ($row->groupIfIndex > 0 && $row->groupIfIndex !== $port) {
                $members[$row->groupIfIndex][] = $port;
            }
        }

        return $members;
    }

    /**
     * Extreme's LAGs do not have an interface of their own but use that of their first, or master, port
     *
     * @return array<int, list<int>> The members of each LAG, all by ifIndex
     */
    private static function fromExtreme(Client $client): array
    {
        $members = [];
        foreach ($client->mibs()->extremePortMib()->extremePortLoadshare2Table() as $row) {
            if ($row->status === RowStatus::active) {
                $members[$row->masterIfIndex] ??= [$row->masterIfIndex];
                if ($row->slaveIfIndex !== $row->masterIfIndex) {
                    $members[$row->masterIfIndex][] = $row->slaveIfIndex;
                }
            }
        }

        return $members;
    }
}
