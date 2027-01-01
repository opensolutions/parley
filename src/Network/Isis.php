<?php

declare(strict_types=1);

namespace Parley\Network;

final readonly class Isis
{
    /**
     * @param string|null $systemId This device's. For example: 1921.6800.1001
     */
    public function __construct(public ?string $systemId, public IsisAdjacencyCollection $adjacencies)
    {
    }
}
