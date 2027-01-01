<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * The parts of a device. For example:
 *
 *     $switch->inventory->ofKind(InventoryKind::PowerSupply)->pluck('serialNumber');
 *
 * @extends Collection<int, InventoryItem>
 */
final readonly class InventoryCollection extends Collection
{
    /**
     * @param array<InventoryItem> $items
     * @internal
     */
    public function __construct(array $items)
    {
        parent::__construct(array_values($items));
    }

    /** Those of any of these kinds */
    public function ofKind(InventoryKind ...$kinds): self
    {
        return $this->filter(fn (InventoryItem $item) => in_array($item->kind, $kinds, true));
    }

    /** Null if it is not here. Capitals do not matter. */
    public function withSerialNumber(string $serialNumber): ?InventoryItem
    {
        return $this->first(fn (InventoryItem $item) => strcasecmp($item->serialNumber ?? '', trim($serialNumber)) === 0);
    }
}
