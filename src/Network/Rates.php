<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * How busy an interface was, on average, between two times. See Counters::since(). Null is anything that the device does not count,
 * or which was reset in between.
 */
final readonly class Rates
{
    /**
     * @param float $seconds How long this is the average of
     * @param float|null $inBps Bits per second
     * @param float|null $inUtilisation The percentage of the interface's speed
     * @param float|null $inPps Packets per second
     * @param float|null $inErrors Per second, as are the rest
     */
    public function __construct(
        public float $seconds,
        public ?float $inBps,
        public ?float $outBps,
        public ?float $inUtilisation,
        public ?float $outUtilisation,
        public ?float $inPps,
        public ?float $outPps,
        public ?float $inErrors,
        public ?float $outErrors,
        public ?float $inDiscards,
        public ?float $outDiscards,
    ) {
    }
}
