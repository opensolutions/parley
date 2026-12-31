<?php

declare(strict_types=1);

namespace Parley\Network;

final readonly class Bgp
{
    /**
     * By the peer's address, followed by the routing instance if it is not the default one. For example: 192.0.2.1 and
     * 192.0.2.1 customers. Many devices only have the default one.
     */
    public BgpSessionCollection $sessions;

    /**
     * @param int|null $as This device's
     * @param string|null $routerId This device's
     * @param array<string, BgpSession> $sessions
     */
    public function __construct(public ?int $as, public ?string $routerId, array $sessions)
    {
        $this->sessions = new BgpSessionCollection($sessions);
    }
}
