<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * A MAC address that a switch knows the location of
 */
final readonly class MacTableEntry
{
    /**
     * @param string $macAddress For example: 00:1b:2c:3d:4e:5f
     * @param int|null $vlan Null if the device does not say
     * @param NetworkInterface|null $interface Null if the device does not say
     * @param bool $isStatic Whether it is from the device's config rather than learned
     */
    public function __construct(
        public string $macAddress,
        public ?int $vlan,
        public ?NetworkInterface $interface,
        public bool $isStatic = false,
    ) {
    }
}
