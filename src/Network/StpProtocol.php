<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

enum StpProtocol: string
{
    case Stp = 'stp';
    case Rstp = 'rstp';
    case Mstp = 'mstp';

    /** Cisco's STP for each VLAN */
    case Pvst = 'pvst';

    /** Cisco's RSTP for each VLAN */
    case RapidPvst = 'rapidPvst';
}
