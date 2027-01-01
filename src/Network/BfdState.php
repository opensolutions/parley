<?php

declare(strict_types=1);

namespace Parley\Network;

enum BfdState: string
{
    /** Shut down in the config of either end */
    case AdminDown = 'admin-down';
    case Down = 'down';
    case Init = 'init';
    case Up = 'up';
}
