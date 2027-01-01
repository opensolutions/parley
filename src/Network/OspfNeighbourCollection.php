<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * Those that a router is using OSPF with. One which has been lost is usually no longer here, and so is not in down().
 *
 * @extends Collection<int, OspfNeighbour>
 */
final readonly class OspfNeighbourCollection extends Collection
{
    /**
     * @param array<OspfNeighbour> $items
     * @internal
     */
    public function __construct(array $items)
    {
        parent::__construct(array_values($items));
    }

    public function up(): self
    {
        return $this->filter(fn (OspfNeighbour $neighbour) => $neighbour->isUp());
    }

    public function down(): self
    {
        return $this->filter(fn (OspfNeighbour $neighbour) => $neighbour->isDown());
    }

    public function onInterface(NetworkInterface $interface): self
    {
        return $this->filter(fn (OspfNeighbour $neighbour) => $neighbour->interface === $interface);
    }
}
