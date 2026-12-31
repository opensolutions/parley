<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * One end of a port which uses LACP
 */
final readonly class LacpState
{
    /**
     * @param bool $isActive Whether it starts the conversation, rather than waiting for the other end to. At least one has to.
     * @param bool $isFast Whether it asks to hear from the other end every second rather than every 30 seconds
     * @param bool $isSynchronised Whether it has put the port in the right LAG
     * @param bool $isCollecting Whether it is accepting packets
     * @param bool $isDistributing Whether it is sending packets
     * @param bool $isDefaulted Whether it has heard nothing, and so is using its config for what it knows about the other end
     * @param bool $isExpired Whether it has stopped hearing from the other end
     */
    public function __construct(
        public bool $isActive,
        public bool $isFast,
        public bool $isSynchronised,
        public bool $isCollecting,
        public bool $isDistributing,
        public bool $isDefaulted,
        public bool $isExpired,
    ) {
    }

    public function isWorking(): bool
    {
        return $this->isSynchronised && $this->isCollecting && $this->isDistributing && !$this->isDefaulted && !$this->isExpired;
    }
}
