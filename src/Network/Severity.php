<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

enum Severity: string
{
    case Warning = 'warning';
    case Critical = 'critical';
}
