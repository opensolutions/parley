<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp;

enum ValueType
{
    case Integer;
    case Unsigned;      // Counter32, Gauge32 and Unsigned32
    case Counter64;
    case TimeTicks;
    case OctetString;
    case ObjectIdentifier;
    case IpAddress;
    case Float;
}
