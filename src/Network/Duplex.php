<?php

declare(strict_types=1);

namespace Parley\Network;

enum Duplex: string
{
    case Full = 'full';
    case Half = 'half';
}
