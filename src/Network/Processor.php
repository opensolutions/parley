<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

final readonly class Processor
{
    /**
     * @param int $load Percentage. This is over the last minute if the device has that.
     */
    public function __construct(public string $name, public int $load)
    {
    }
}
