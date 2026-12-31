<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * One of the queues for what an interface sends. Counts are since the device started counting.
 */
final readonly class Queue
{
    /**
     * @param int $number The device's number for it, which can be from 0
     * @param string|null $name What it is for. For example: best-effort, multicast
     * @param int|string|null $packets Sent
     * @param int|string|null $octets Sent
     */
    public function __construct(
        public int $number,
        public ?string $name = null,
        public int|string|null $packets = null,
        public int|string|null $octets = null,
        public int|string|null $droppedPackets = null,
        public int|string|null $droppedOctets = null,
    ) {
    }
}
