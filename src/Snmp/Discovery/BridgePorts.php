<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Snmp\Client;

/**
 * The bridge MIBs have their own port numbers
 *
 * @internal
 */
final class BridgePorts
{
    /** @var array<int, int>|null */
    private ?array $ports = null;

    public function __construct(private readonly Client $client, private readonly Discoverer $discoverer)
    {
    }

    /**
     * @return int|null The ifIndex. With Junos this is of the port, as what it has is a unit of it such as xe-0/0/1.0.
     */
    public function find(?int $port): ?int
    {
        if ($this->ports === null) {
            $this->ports = [];
            foreach ($this->client->mibs()->bridgeMib()->dot1dBasePortTable() as $number => $row) {
                if ($row->portIfIndex > 0) {
                    $this->ports[$number] = $row->portIfIndex;
                }
            }
        }

        $ifIndex = $this->ports[$port ?? 0] ?? null;
        // without any of these, they are the same numbers. Not with Cisco, which just has none for some VLANs.
        if ($this->ports === [] && $port > 0 && !$this->discoverer->hasMibsForEachVlan()) {
            $ifIndex = $port;
        }

        return $ifIndex === null ? null : $this->discoverer->parents()[$ifIndex] ?? $ifIndex;
    }

    /**
     * @param list<int> $ports
     * @return list<int> The ifIndex of each, less any that are not known
     */
    public function all(array $ports): array
    {
        return array_values(array_filter(array_map($this->find(...), $ports)));
    }
}
