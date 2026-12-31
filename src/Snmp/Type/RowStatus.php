<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Type;

/**
 * RowStatus from SNMPv2-TC
 */
enum RowStatus: int
{
    case active = 1;
    case notInService = 2;
    case notReady = 3;
    case createAndGo = 4;
    case createAndWait = 5;
    case destroy = 6;
}
