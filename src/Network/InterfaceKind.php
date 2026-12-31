<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What an interface really is, as opposed to the type that the device gives it
 */
enum InterfaceKind: string
{
    /** A port that you can plug something in to. On some devices (Extreme), it can also be a LAG. */
    case Physical = 'physical';

    /** Also known as a port channel, bundle, trunk, aggregated Ethernet... */
    case Lag = 'lag';

    /** Part of another interface. For example, ae1.100. */
    case Subinterface = 'subinterface';

    /** The device's own interface in a VLAN */
    case Vlan = 'vlan';

    case Loopback = 'loopback';
    case Tunnel = 'tunnel';

    /** An Ethernet interface within the device */
    case Internal = 'internal';

    case Other = 'other';
}
