<?php

declare(strict_types=1);

namespace Parley\Network;

final readonly class Ospf
{
    /**
     * @param string|null $routerId This device's
     */
    public function __construct(public ?string $routerId, public OspfNeighbourCollection $neighbours)
    {
    }
}
