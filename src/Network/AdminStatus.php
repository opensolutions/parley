<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What state an interface is configured to be in
 */
enum AdminStatus: string
{
    case Up = 'up';
    case Down = 'down';
    case Testing = 'testing';
}
