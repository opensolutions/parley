<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * BGP sessions, by the peer's address. For example:
 *
 *     $router->bgp?->sessions->ipv6()->down();
 *
 * @extends Collection<string, BgpSession>
 */
final readonly class BgpSessionCollection extends Collection implements \JsonSerializable
{
    public function established(): self
    {
        return $this->filter(fn (BgpSession $session) => $session->isEstablished());
    }

    /** Those which are not established but should be. This leaves out any which are shut down in the device's config. */
    public function down(): self
    {
        return $this->filter(fn (BgpSession $session) => $session->isDown());
    }

    /** Those with peers in any of these */
    public function withAs(int ...$as): self
    {
        return $this->filter(fn (BgpSession $session) => in_array($session->as, $as, true));
    }

    public function ipv4(): self
    {
        return $this->filter(fn (BgpSession $session) => !$session->isIpv6());
    }

    public function ipv6(): self
    {
        return $this->filter(fn (BgpSession $session) => $session->isIpv6());
    }

    /**
     * @return array<string, BgpSession>
     */
    public function jsonSerialize(): array
    {
        return $this->all();
    }
}
