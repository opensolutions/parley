<?php

declare(strict_types=1);

namespace Parley\Network;

enum InventoryKind: string
{
    case Chassis = 'chassis';
    /** A line card, a supervisor or anything else which plugs in to it */
    case Module = 'module';
    case PowerSupply = 'power-supply';
    case Fan = 'fan';
    case Transceiver = 'transceiver';
    case Storage = 'storage';
}
