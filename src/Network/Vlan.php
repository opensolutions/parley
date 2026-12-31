<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * A VLAN on one device
 */
final class Vlan
{
    /** The interfaces which are in this VLAN, tagged or not, by ifIndex */
    public InterfaceCollection $interfaces {
        get => $this->device->collect(array_values(array_unique([...$this->taggedIndexes, ...$this->untaggedIndexes])));
    }

    /** By ifIndex. These are trunk ports. */
    public InterfaceCollection $tagged {
        get => $this->device->collect($this->taggedIndexes);
    }

    /** By ifIndex. These are access ports, and trunk ports with this as their native VLAN. */
    public InterfaceCollection $untagged {
        get => $this->device->collect($this->untaggedIndexes);
    }

    /** @var list<MacTableEntry> See Device::macTableFor() */
    public array $macTable {
        get => $this->device->macTableFor($this->id);
    }

    /**
     * @param int $id The number in the tag
     * @param list<int> $taggedIndexes
     * @param list<int> $untaggedIndexes
     * @internal Use Device::$vlans
     */
    public function __construct(
        private readonly Device $device,
        public readonly int $id,
        public readonly ?string $name,
        private readonly array $taggedIndexes,
        private readonly array $untaggedIndexes,
    ) {
    }

    /** @internal */
    public function isTagged(int $ifIndex): bool
    {
        return in_array($ifIndex, $this->taggedIndexes, true);
    }

    /** @internal */
    public function isUntagged(int $ifIndex): bool
    {
        return in_array($ifIndex, $this->untaggedIndexes, true);
    }
}
