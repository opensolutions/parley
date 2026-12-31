<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * One of the tables in a switch's chips, such as for MAC addresses, routes or access lists. When one is full, the switch cannot do more
 * of whatever it is for, or may do so slowly.
 */
final readonly class HardwareTable
{
    /** Percentage, of what this feature uses and could still use */
    public float $percentUsed;

    /**
     * @param string $name The vendor's own. For example: TCAM
     * @param string|null $feature What is using it, as features can share a table. Null is all of them.
     * @param string|null $part Which chip this is in, if each has its own
     * @param int $free How many more would fit. Features which share a table also share what is free.
     * @param int|null $highest The most that have been used at any time
     */
    public function __construct(
        public string $name,
        public ?string $feature,
        public ?string $part,
        public int $used,
        public int $free,
        public ?int $highest = null,
    ) {
        $this->percentUsed = $used + $free <= 0 ? 0.0 : round(100 * $used / ($used + $free), 1);
    }
}
