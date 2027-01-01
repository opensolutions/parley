<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * Addresses that a number of routers share, so that one of them can take over from another. This is for VRRP, and for Cisco's HSRP.
 * Anything that the device does not say is null.
 */
final readonly class VirtualRouter
{
    /**
     * @param string $protocol VRRP or HSRP
     * @param list<string> $addresses Those which are shared
     * @param string|null $activeAddress The real address of the router which has them now
     */
    public function __construct(
        public int $id,
        public string $protocol,
        public ?VirtualRouterState $state,
        public array $addresses,
        public ?NetworkInterface $interface = null,
        public ?int $priority = null,
        public ?string $activeAddress = null,
        public ?string $instance = null,
    ) {
    }

    /** Whether this router is the one which has the addresses */
    public function isActive(): bool
    {
        return $this->state === VirtualRouterState::Active;
    }
}
