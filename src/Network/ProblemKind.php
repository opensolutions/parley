<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

enum ProblemKind: string
{
    case Alarm = 'alarm';
    case Hardware = 'hardware';
    case Temperature = 'temperature';
    case HardwareTable = 'hardware-table';
    case ErrorDisabled = 'error-disabled';
    case Transceiver = 'transceiver';
    case Lag = 'lag';
    case Duplex = 'duplex';
    case Bgp = 'bgp';
}
