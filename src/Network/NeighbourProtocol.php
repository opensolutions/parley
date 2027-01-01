<?php

declare(strict_types=1);

namespace Parley\Network;

enum NeighbourProtocol: string
{
    case Lldp = 'lldp';
    case Cdp = 'cdp';
    /** MikroTik's own */
    case Mndp = 'mndp';
}
