<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * How many routes a device has. Anything that it does not say is null.
 */
final readonly class RouteCount
{
    /**
     * @param int|null $total Both IPv4 and IPv6
     */
    public function __construct(public ?int $total, public ?int $ipv4 = null, public ?int $ipv6 = null)
    {
    }
}
