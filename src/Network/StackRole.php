<?php

declare(strict_types=1);

namespace Parley\Network;

enum StackRole: string
{
    /** The one in charge. Vendors also call this active or master. */
    case Primary = 'primary';
    /** What takes over from it. Also known as standby. */
    case Backup = 'backup';
    case Member = 'member';
}
