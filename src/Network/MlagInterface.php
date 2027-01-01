<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * A LAG which is spread over a pair of switches
 */
final readonly class MlagInterface
{
    /**
     * @param int $id Which is the same on both switches
     * @param NetworkInterface|null $interface This switch's LAG
     * @param bool|null $isUp Whether this switch's is up
     * @param bool|null $isPeerUp Whether the other switch's is up
     */
    public function __construct(
        public int $id,
        public ?NetworkInterface $interface,
        public ?bool $isUp,
        public ?bool $isPeerUp,
    ) {
    }

    /** Whether one switch's is up and the other's is not, and so there is nothing to take over */
    public function isPartial(): bool
    {
        return $this->isUp !== null && $this->isPeerUp !== null && $this->isUp !== $this->isPeerUp;
    }
}
