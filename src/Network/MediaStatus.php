<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What state a port or transceiver is in
 */
enum MediaStatus: string
{
    case Operational = 'operational';
    case Standby = 'standby';
    case Shutdown = 'shutdown';
    case Reset = 'reset';
    case Unknown = 'unknown';
    case Other = 'other';
}
