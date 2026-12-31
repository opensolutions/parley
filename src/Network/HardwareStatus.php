<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

enum HardwareStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Failed = 'failed';

    /** Present but not on, such as a power supply which is not plugged in */
    case Off = 'off';

    case Absent = 'absent';
}
