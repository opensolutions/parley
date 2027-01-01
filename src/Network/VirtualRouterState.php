<?php

declare(strict_types=1);

namespace Parley\Network;

enum VirtualRouterState: string
{
    /** This router has the addresses. VRRP calls this master. */
    case Active = 'active';
    /** Another router has them, and this one can take over */
    case Backup = 'backup';
    /** It is not taking part, such as when its interface is down */
    case Down = 'down';
}
