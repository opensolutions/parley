<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

enum NeighbourProtocol: string
{
    case Lldp = 'lldp';
    case Cdp = 'cdp';
}
