<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

/**
 * How a reading compares to its limits
 */
enum ReadingStatus
{
    case ok;
    case warning;
    case alarm;
}
