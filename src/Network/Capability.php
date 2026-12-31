<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What a neighbour says that it does
 */
enum Capability: string
{
    case Router = 'router';

    /** A switch */
    case Bridge = 'bridge';

    case Repeater = 'repeater';
    case WlanAccessPoint = 'wlanAccessPoint';
    case Telephone = 'telephone';
    case DocsisCableDevice = 'docsisCableDevice';

    /** A server, etc. */
    case StationOnly = 'stationOnly';

    case Other = 'other';
}
