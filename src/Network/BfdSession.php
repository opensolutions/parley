<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * What quickly notices that a path to another device has failed, for BGP and others to use. Anything that the device does not say is null.
 */
final readonly class BfdSession
{
    /**
     * @param string|null $address The other device's
     * @param NetworkInterface|null $interface This device's. There is none if the other is more than one hop away.
     * @param string|null $reason Why it was last down. For example: Control Detection Time Expired
     */
    public function __construct(
        public ?string $address,
        public ?string $localAddress,
        public ?BfdState $state,
        public ?NetworkInterface $interface = null,
        public ?\DateTimeImmutable $upSince = null,
        public ?string $reason = null,
        public ?string $instance = null,
    ) {
    }

    public function isUp(): bool
    {
        return $this->state === BfdState::Up;
    }

    /** Whether it is not up but should be. This is false if it is shut down in the config. */
    public function isDown(): bool
    {
        return $this->state === BfdState::Down || $this->state === BfdState::Init;
    }
}
