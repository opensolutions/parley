<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * For example:
 *
 *     $router->bfdSessions->down();
 *
 * @extends Collection<int, BfdSession>
 */
final readonly class BfdSessionCollection extends Collection
{
    /**
     * @param array<BfdSession> $items
     * @internal
     */
    public function __construct(array $items)
    {
        parent::__construct(array_values($items));
    }

    public function up(): self
    {
        return $this->filter(fn (BfdSession $session) => $session->isUp());
    }

    public function down(): self
    {
        return $this->filter(fn (BfdSession $session) => $session->isDown());
    }

    public function onInterface(NetworkInterface $interface): self
    {
        return $this->filter(fn (BfdSession $session) => $session->interface === $interface);
    }
}
