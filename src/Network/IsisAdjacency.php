<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * Another router that this one is using IS-IS with. Anything that the device does not say is null.
 */
final readonly class IsisAdjacency
{
    /**
     * @param string $systemId The other router's. For example: 1921.6800.1001
     * @param string|null $name The other router's
     * @param list<int> $levels 1, 2 or both
     * @param NetworkInterface|null $interface This device's
     * @param list<string> $addresses The other router's
     */
    public function __construct(
        public string $systemId,
        public ?string $name,
        public ?IsisState $state,
        public array $levels = [],
        public ?NetworkInterface $interface = null,
        public array $addresses = [],
        public ?\DateTimeImmutable $upSince = null,
        public ?string $instance = null,
    ) {
    }

    public function isUp(): bool
    {
        return $this->state === IsisState::Up;
    }

    /** Whether the device says that it is anything else */
    public function isDown(): bool
    {
        return $this->state !== null && !$this->isUp();
    }
}
