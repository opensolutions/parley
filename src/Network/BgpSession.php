<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * A BGP session with a peer. Anything that the device does not say is null.
 */
final readonly class BgpSession
{
    /**
     * @param string $address The peer's
     * @param int|null $as The peer's
     * @param string|null $routerId The peer's
     * @param string|null $description From the device's config
     * @param bool|null $isEnabled Whether it is not shut down in the device's config
     * @param int|null $stateFor How long it has been established or, if it is not, since it was. In seconds.
     * @param array<string, BgpPrefixes> $prefixes By address family. For example: ipv6 unicast
     * @param string|null $lastError For example: Hold Timer Expired
     * @param string|null $instance The routing instance (VRF) by name or, if the device does not say, by number. Null is the default.
     */
    public function __construct(
        public string $address,
        public ?int $as,
        public ?string $routerId,
        public ?string $localAddress,
        public ?int $localAs,
        public ?string $description,
        public ?BgpState $state,
        public ?bool $isEnabled,
        public ?int $stateFor,
        public array $prefixes,
        public ?int $updatesReceived,
        public ?int $updatesSent,
        public ?string $lastError,
        public ?string $instance = null,
    ) {
    }

    public function isEstablished(): bool
    {
        return $this->state === BgpState::Established;
    }

    /** Whether it is not established but should be. This is false if it is shut down in the device's config. */
    public function isDown(): bool
    {
        return $this->isEnabled !== false && $this->state !== null && !$this->isEstablished();
    }

    public function isIpv6(): bool
    {
        return str_contains($this->address, ':');
    }
}
