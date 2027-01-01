<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * A filesystem that a device can write to
 */
final readonly class Disk
{
    /** Percentage */
    public float $percentUsed;

    /**
     * @param string $name For example: /var
     * @param int $used In bytes
     * @param int $total In bytes
     */
    public function __construct(public string $name, public int $used, public int $total)
    {
        $this->percentUsed = $total === 0 ? 0.0 : round(100 * $used / $total, 1);
    }
}
