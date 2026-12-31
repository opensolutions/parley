<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

enum StpState: string
{
    case Forwarding = 'forwarding';
    case Learning = 'learning';
    case Listening = 'listening';

    /** With RSTP, this is known as discarding */
    case Blocking = 'blocking';

    case Disabled = 'disabled';
    case Broken = 'broken';
}
