<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * The MAC address of an IP address, from ARP for IPv4 or neighbour discovery for IPv6
 */
final readonly class ArpEntry
{
    /**
     * @param string $macAddress For example: 00:1b:2c:3d:4e:5f
     * @param bool $isStatic Whether it is from the device's config rather than learned
     */
    public function __construct(
        public string $ipAddress,
        public string $macAddress,
        public ?NetworkInterface $interface,
        public bool $isStatic = false,
    ) {
    }
}
