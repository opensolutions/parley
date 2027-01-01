<?php

declare(strict_types=1);

namespace Parley\Network;

enum IsisState: string
{
    case Down = 'down';
    case Initialising = 'initialising';
    case Up = 'up';
    case Failed = 'failed';
}
