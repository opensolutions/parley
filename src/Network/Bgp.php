<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

final readonly class Bgp
{
    /**
     * @param int|null $as This device's
     * @param string|null $routerId This device's
     * @param array<string, BgpSession> $sessions By the peer's address, followed by the routing instance if it is not the default one. For
     *                                            example: 192.0.2.1 and 192.0.2.1 customers. Many devices only have the default one.
     */
    public function __construct(public ?int $as, public ?string $routerId, public array $sessions)
    {
    }
}
