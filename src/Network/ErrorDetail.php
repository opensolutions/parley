<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What was wrong with the packets in an interface's $inErrors and $outErrors. Null is anything that the device does not count.
 */
final readonly class ErrorDetail
{
    /**
     * @param int|string|null $fcs Received with the wrong checksum. A cable, connector or transceiver is the usual cause.
     * @param int|string|null $alignment Received without a whole number of bytes
     * @param int|string|null $symbol Received when the signal was not valid. The usual causes are as for the checksum.
     * @param int|string|null $tooLong Received, but over the maximum size. The MTU may be different at the other end.
     * @param int|string|null $lateCollisions If only one end is half duplex
     * @param int|string|null $internalIn Any others received
     * @param int|string|null $internalOut Any others sent
     */
    public function __construct(
        public int|string|null $fcs = null,
        public int|string|null $alignment = null,
        public int|string|null $symbol = null,
        public int|string|null $tooLong = null,
        public int|string|null $lateCollisions = null,
        public int|string|null $internalIn = null,
        public int|string|null $internalOut = null,
    ) {
    }
}
