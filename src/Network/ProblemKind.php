<?php

declare(strict_types=1);

namespace Parley\Network;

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
    case BgpPrefixLimit = 'bgp-prefix-limit';
    case Ospf = 'ospf';
    case Isis = 'isis';
    case Bfd = 'bfd';
    case VirtualRouter = 'virtual-router';
    case Stack = 'stack';
    case Mlag = 'mlag';
    case Disk = 'disk';
}
