<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What state an interface is really in
 */
enum OperStatus: string
{
    case Up = 'up';
    case Down = 'down';
    case Testing = 'testing';
    case Unknown = 'unknown';
    case Dormant = 'dormant';
    case NotPresent = 'notPresent';
    case LowerLayerDown = 'lowerLayerDown';
}
