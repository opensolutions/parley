<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * An interface in one spanning tree. Anything that the device does not say is null.
 */
final readonly class StpPort
{
    public function __construct(public NetworkInterface $interface, public ?StpRole $role, public ?StpState $state, public ?int $cost)
    {
    }
}
