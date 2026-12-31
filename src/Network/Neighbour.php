<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What is at the other end of a cable, as it announces itself using LLDP or CDP. Anything that it does not say is null.
 */
final readonly class Neighbour
{
    /**
     * @param string|null $name Usually its host name
     * @param string|null $port The interface at its end. For example: Ethernet1. Junos does not send the name if the interface has a
     *                          description, and then this is that.
     * @param string|null $portDescription What its operator, or sometimes its vendor, calls that interface
     * @param string|null $description Usually its software version
     * @param string|null $platform What it is. Only with CDP.
     * @param string|null $chassisId What identifies it, which is usually a MAC address. Only with LLDP.
     * @param list<string> $addresses The IP addresses to manage it with
     * @param list<Capability> $capabilities
     * @param int|null $nativeVlan Only with CDP
     * @param string|null $portId What identifies the interface at its end. With Junos this is its ifIndex. Only with LLDP.
     */
    public function __construct(
        public NeighbourProtocol $protocol,
        public ?string $name = null,
        public ?string $port = null,
        public ?string $portDescription = null,
        public ?string $description = null,
        public ?string $platform = null,
        public ?string $chassisId = null,
        public array $addresses = [],
        public array $capabilities = [],
        public ?int $nativeVlan = null,
        public ?string $portId = null,
    ) {
    }

    public function is(Capability $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }

    /**
     * To compare names: devices can give theirs with a domain, in another case or, with NX-OS, followed by a serial number
     *
     * @internal
     */
    public static function key(?string $name): string
    {
        $name = strtolower(trim($name ?? ''));

        return filter_var($name, FILTER_VALIDATE_IP) !== false ? $name : (preg_split('/[.(]/', $name, 2) ?: [''])[0];
    }
}
