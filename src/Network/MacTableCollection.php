<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * MAC addresses and where they are. For example:
 *
 *     $switch->macTable->forMac('001b.2c3d.4e5f')->first()?->interface;
 *
 * @extends Collection<int, MacTableEntry>
 */
final readonly class MacTableCollection extends Collection
{
    /**
     * @param array<MacTableEntry> $entries
     * @internal
     */
    public function __construct(array $entries)
    {
        parent::__construct(array_values($entries));
    }

    /**
     * There can be more than one, as an address can be in more than one VLAN
     *
     * @param string $macAddress In any format. For example: 00:1b:2c:3d:4e:5f, 00-1B-2C-3D-4E-5F, 001b.2c3d.4e5f or 001b2c3d4e5f
     * @throws \InvalidArgumentException If it is not a MAC address
     */
    public function forMac(string $macAddress): self
    {
        $macAddress = MacAddress::normalise($macAddress);

        return $this->filter(fn (MacTableEntry $entry) => $entry->macAddress === $macAddress);
    }

    /**
     * Those in any of these VLANs. This leaves out any where the device does not say which VLAN it is.
     *
     * If you only need one VLAN then Device::macTableFor() is quicker, as this is after getting all of them.
     */
    public function onVlan(int ...$vlans): self
    {
        return $this->filter(fn (MacTableEntry $entry) => in_array($entry->vlan, $vlans, true));
    }

    /** If this is in a LAG, these are those of the LAG as that is what learns them */
    public function onInterface(NetworkInterface $interface): self
    {
        $where = $interface->lag ?? $interface;

        return $this->filter(fn (MacTableEntry $entry) => $entry->interface === $where);
    }

    /** Those which were learned, rather than being from the device's config */
    public function dynamic(): self
    {
        return $this->filter(fn (MacTableEntry $entry) => !$entry->isStatic);
    }
}
