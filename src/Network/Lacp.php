<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * How a port of a LAG is getting on with the other end, using LACP
 */
final readonly class Lacp
{
    /**
     * @param LacpState $ours What this end says
     * @param LacpState $theirs What the other end last said
     * @param string|null $partner The MAC address of the device at the other end. Null if there is no answer.
     * @param int|null $partnerKey The number that the other end has for the LAG
     * @param int|null $partnerPort The number that the other end has for the port
     */
    public function __construct(
        public LacpState $ours,
        public LacpState $theirs,
        public ?string $partner = null,
        public ?int $partnerKey = null,
        public ?int $partnerPort = null,
        public int|string|null $pdusReceived = null,
        public int|string|null $pdusSent = null,
    ) {
    }

    /** Whether both ends are using this port */
    public function isWorking(): bool
    {
        return $this->ours->isWorking() && $this->theirs->isWorking();
    }
}
