<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * Those that a router is using IS-IS with. One which has been lost is only here for a while, and so is then not in down().
 *
 * @extends Collection<int, IsisAdjacency>
 */
final readonly class IsisAdjacencyCollection extends Collection
{
    /**
     * @param array<IsisAdjacency> $items
     * @internal
     */
    public function __construct(array $items)
    {
        parent::__construct(array_values($items));
    }

    public function up(): self
    {
        return $this->filter(fn (IsisAdjacency $adjacency) => $adjacency->isUp());
    }

    public function down(): self
    {
        return $this->filter(fn (IsisAdjacency $adjacency) => $adjacency->isDown());
    }

    public function onInterface(NetworkInterface $interface): self
    {
        return $this->filter(fn (IsisAdjacency $adjacency) => $adjacency->interface === $interface);
    }
}
