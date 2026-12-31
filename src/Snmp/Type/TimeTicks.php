<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Type;

/**
 * A time in hundredths of a second, usually since the device's SNMP agent started. Wraps after about 497 days.
 */
final readonly class TimeTicks
{
    public float $seconds;

    public function __construct(public int $ticks)
    {
        $this->seconds = $ticks / 100;
    }
}
