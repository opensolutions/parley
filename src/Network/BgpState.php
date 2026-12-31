<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

enum BgpState: string
{
    case Idle = 'idle';
    case Connect = 'connect';
    case Active = 'active';
    case OpenSent = 'opensent';
    case OpenConfirm = 'openconfirm';
    case Established = 'established';
}
