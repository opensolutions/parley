<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * Anything that the device does not say is null.
 *
 * The root, cost, etc. are of the main tree: the only one, instance 0 with MSTP or, with Cisco's PVST, usually that of VLAN 1. With
 * PVST each VLAN can have another root, and so see each of the instances.
 */
final readonly class SpanningTree
{
    /**
     * @param string|null $bridge This device's own MAC address, as other bridges see it
     * @param int|null $priority This device's. The lowest becomes the root.
     * @param string|null $root The MAC address of the root bridge
     * @param int|null $rootPriority
     * @param int|null $rootCost Zero if this is the root
     * @param NetworkInterface|null $rootPort The way to the root. Null if this is the root.
     * @param int|null $topologyChanges How many there have been
     * @param int|null $lastTopologyChange How long ago that was, in seconds
     * @param array<int, StpInstance> $instances By ID
     */
    public function __construct(
        public ?StpProtocol $protocol,
        public ?string $bridge,
        public ?int $priority,
        public ?string $root,
        public ?int $rootPriority,
        public ?int $rootCost,
        public ?NetworkInterface $rootPort,
        public ?int $topologyChanges,
        public ?int $lastTopologyChange,
        public array $instances,
    ) {
    }

    /** Whether this device is the root bridge of the main tree */
    public function isRoot(): bool
    {
        return $this->root !== null && $this->root === $this->bridge;
    }
}
