<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\Queue;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\AristaQueueMib\PacketType;

/**
 * The queues for what interfaces send. There is no standard MIB for these.
 *
 * @internal
 */
final class Queues
{
    /**
     * @return array<int, list<Queue>> By ifIndex
     */
    public static function find(Client $client, Discoverer $discoverer): array
    {
        return match (true) {
            $discoverer->isFrom(Discoverer::ARISTA) => self::arista($client),
            $discoverer->isFrom(Discoverer::JUNIPER) => self::juniper($client),
            default => [],
        };
    }

    /**
     * @return array<int, list<Queue>>
     */
    private static function arista(Client $client): array
    {
        $queues = [];
        foreach ($client->mibs()->aristaQueueMib()->aristaEgressQueueTable()->valid() as $row) {
            $queues[$row->ifIndex][] = new Queue(
                $row->queueIndex,
                match (PacketType::tryFrom($row->packetType)) {
                    PacketType::unicast => 'unicast',
                    PacketType::multicast => 'multicast',
                    default => null,
                },
                $row->queuePkts,
                $row->queueBytes,
                $row->queuePktsDropped,
                $row->queueBytesDropped,
            );
        }

        return $queues;
    }

    /**
     * @return array<int, list<Queue>>
     */
    private static function juniper(Client $client): array
    {
        $mib = $client->mibs()->juniperCosMib();

        // these are from the device's config, and more than one can use the same queue
        $names = [];
        foreach ($mib->jnxCosFcTable()->valid('fcQueueNr') as $class) {
            $names[$class->fcQueueNr][] = $class->fcName;
        }

        $queues = [];
        foreach ($mib->jnxCosQstatTable()->valid('txedPkts') as $row) {
            $queues[$row->ifIndex][] = new Queue(
                $row->queueNr,
                isset($names[$row->queueNr]) ? implode(', ', $names[$row->queueNr]) : null,
                $row->txedPkts,
                $row->txedBytes,
                $row->totalDropPkts,
                $row->totalDropBytes,
            );
        }

        return $queues;
    }
}
