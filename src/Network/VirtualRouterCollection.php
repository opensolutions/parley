<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * For example:
 *
 *     $router->virtualRouters->active();
 *
 * @extends Collection<int, VirtualRouter>
 */
final readonly class VirtualRouterCollection extends Collection
{
    /**
     * @param array<VirtualRouter> $items
     * @internal
     */
    public function __construct(array $items)
    {
        parent::__construct(array_values($items));
    }

    /** Those which this router has the addresses of */
    public function active(): self
    {
        return $this->filter(fn (VirtualRouter $router) => $router->isActive());
    }

    public function backup(): self
    {
        return $this->filter(fn (VirtualRouter $router) => $router->state === VirtualRouterState::Backup);
    }

    public function onInterface(NetworkInterface $interface): self
    {
        return $this->filter(fn (VirtualRouter $router) => $router->interface === $interface);
    }
}
