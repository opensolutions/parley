<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

final readonly class Memory
{
    /** Percentage */
    public float $percentUsed;

    /**
     * @param int $used In bytes
     * @param int $total In bytes
     */
    public function __construct(public string $name, public int $used, public int $total)
    {
        $this->percentUsed = $total === 0 ? 0.0 : round(100 * $used / $total, 1);
    }
}
