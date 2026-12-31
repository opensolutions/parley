<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * There is just one spanning tree on most devices, but there can be one for each VLAN or, with MSTP, for each group of them
 */
final readonly class StpInstance
{
    /**
     * @param int $id With PVST, the VLAN. With MSTP, the instance. Otherwise zero.
     * @param list<int>|null $vlans Those which use this, if the device says
     * @param array<int, StpPort> $ports By ifIndex
     * @param bool|null $isRoot Whether this device is the root of this tree
     * @param string|null $root The MAC address of the root bridge
     * @param int|null $rootCost Zero if this device is the root
     * @param NetworkInterface|null $rootPort The way to the root. Null if this device is the root.
     */
    public function __construct(
        public int $id,
        public ?array $vlans,
        public array $ports,
        public ?bool $isRoot = null,
        public ?string $root = null,
        public ?int $rootPriority = null,
        public ?int $rootCost = null,
        public ?NetworkInterface $rootPort = null,
    ) {
    }
}
