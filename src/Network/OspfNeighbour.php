<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * Another router that this one is using OSPF with. Anything that the device does not say is null.
 */
final readonly class OspfNeighbour
{
    /**
     * @param string|null $address For OSPFv3 this is link-local
     * @param int $version 2 for IPv4, or 3 for IPv6
     * @param NetworkInterface|null $interface This device's
     * @param string|null $area For example: 0.0.0.0
     * @param int|null $priority For becoming the designated router
     * @param int|null $stateChanges How many times the state has changed, or there has been an error
     * @param string|null $instance The routing instance (VRF). Null is the default, or if the device does not say.
     */
    public function __construct(
        public string $routerId,
        public ?string $address,
        public int $version,
        public ?OspfState $state,
        public ?NetworkInterface $interface = null,
        public ?string $area = null,
        public ?int $priority = null,
        public ?int $stateChanges = null,
        public ?string $instance = null,
    ) {
    }

    /** Whether it is as it should be. This is either full, or two-way as that can be normal. */
    public function isUp(): bool
    {
        return $this->state === OspfState::Full || $this->state === OspfState::TwoWay;
    }

    /** Whether the device says that it is anything else */
    public function isDown(): bool
    {
        return $this->state !== null && !$this->isUp();
    }
}
