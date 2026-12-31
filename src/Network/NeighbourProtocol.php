<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

enum NeighbourProtocol: string
{
    case Lldp = 'lldp';
    case Cdp = 'cdp';
}
