<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * The MAC addresses of IP addresses. For example:
 *
 *     $router->arpTable->forIp('192.0.2.1')->first()?->macAddress;
 *
 * @extends Collection<int, ArpEntry>
 */
final readonly class ArpTableCollection extends Collection
{
    /**
     * @param array<ArpEntry> $entries
     * @internal
     */
    public function __construct(array $entries)
    {
        parent::__construct(array_values($entries));
    }

    /**
     * There can be more than one, as an address can be on more than one interface
     *
     * @param string $ipAddress IPv4 or IPv6. It does not matter how an IPv6 address is shortened.
     * @throws \InvalidArgumentException If it is not an IP address
     */
    public function forIp(string $ipAddress): self
    {
        if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
            throw new \InvalidArgumentException("Not an IP address: $ipAddress");
        }
        $ipAddress = inet_ntop((string) inet_pton($ipAddress));

        return $this->filter(fn (ArpEntry $entry) => $entry->ipAddress === $ipAddress);
    }

    /**
     * @param string $macAddress In any format. For example: 00:1b:2c:3d:4e:5f, 00-1B-2C-3D-4E-5F, 001b.2c3d.4e5f or 001b2c3d4e5f
     * @throws \InvalidArgumentException If it is not a MAC address
     */
    public function forMac(string $macAddress): self
    {
        $macAddress = MacAddress::normalise($macAddress);

        return $this->filter(fn (ArpEntry $entry) => $entry->macAddress === $macAddress);
    }

    /** This is usually a VLAN's interface, a subinterface or a LAG, rather than a port */
    public function onInterface(NetworkInterface $interface): self
    {
        return $this->filter(fn (ArpEntry $entry) => $entry->interface === $interface);
    }

    /** Those which were learned, rather than being from the device's config */
    public function dynamic(): self
    {
        return $this->filter(fn (ArpEntry $entry) => !$entry->isStatic);
    }
}
