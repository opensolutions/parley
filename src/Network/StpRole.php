<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

enum StpRole: string
{
    /** This is the way to the root bridge */
    case Root = 'root';

    case Designated = 'designated';

    /** Another way to the root bridge, for if the root port fails */
    case Alternate = 'alternate';

    case Backup = 'backUp';
    case Boundary = 'boundary';
    case Master = 'master';
    case Disabled = 'disabled';
}
