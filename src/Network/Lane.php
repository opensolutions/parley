<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * One of the lasers in a transceiver. Most have one, but 40G and 100G often have four.
 */
final readonly class Lane
{
    /**
     * @param int $number From 1
     * @param Reading|null $rxPower Light received, in dBm
     * @param Reading|null $txPower Light sent, in dBm
     * @param Reading|null $bias The laser's current, in mA. This increases as a laser wears out.
     */
    public function __construct(
        public int $number,
        public ?Reading $rxPower = null,
        public ?Reading $txPower = null,
        public ?Reading $bias = null,
    ) {
    }
}
