<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Device;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Mib\IANAifTypeMib\IANAifType;
use OpenSolutions\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Snmp\Type\RowStatus;

/**
 * A link aggregation group. Also known as a port channel, bundle, trunk, aggregated Ethernet...
 */
final readonly class Lag
{
    /**
     * @param int $ifIndex Of the LAG itself
     * @param IfEntry $interface The LAG itself
     * @param array<int, IfEntry> $members By ifIndex. With LACP, these are the interfaces which are currently attached. Can be empty.
     */
    private function __construct(public int $ifIndex, public IfEntry $interface, public array $members)
    {
    }

    /**
     * @return array<int, self> By ifIndex
     * @internal
     */
    public static function all(Client $device): array
    {
        $interfaces = $device->interfaces();

        $empty = [];
        foreach ($interfaces as $interface) {
            if ($interface->type === IANAifType::ieee8023adLag) {
                $empty[$interface->index] = [];
            }
        }

        // LACP first. The interface stack then adds any LAGs which that does not have, such as static ones.
        $members = self::fromLacp($device) + self::fromInterfaceStack($device, $empty) + $empty;
        ksort($members);

        $lags = [];
        foreach ($members as $ifIndex => $ports) {
            sort($ports);
            $lags[$ifIndex] = new self(
                $ifIndex,
                $interfaces->row($ifIndex),
                array_combine($ports, array_map($interfaces->row(...), $ports)),
            );
        }

        return $lags;
    }

    /**
     * @return array<int, list<int>> The members of each LAG, all by ifIndex
     */
    private static function fromLacp(Client $device): array
    {
        $members = [];
        foreach ($device->mibs()->ieee8023LagMib()->dot3adAggPortTable() as $port) {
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
     * @param array<int, mixed> $lags By ifIndex
     * @return array<int, list<int>> The members of each LAG, all by ifIndex
     */
    private static function fromInterfaceStack(Client $device, array $lags): array
    {
        $members = [];
        foreach ($device->mibs()->ifMib()->ifStackTable() as $layers) {
            // zero is the bottom of the stack
            if (isset($lags[$layers->higherLayer]) && $layers->lowerLayer !== 0 && $layers->status === RowStatus::active) {
                $members[$layers->higherLayer][] = $layers->lowerLayer;
            }
        }

        return $members;
    }
}
