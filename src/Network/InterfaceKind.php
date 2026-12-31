<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

/**
 * What an interface really is, as opposed to the type that the device gives it
 */
enum InterfaceKind
{
    /** A port that you can plug something in to. On some devices (Extreme), it can also be a LAG. */
    case physical;

    /** Also known as a port channel, bundle, trunk, aggregated Ethernet... */
    case lag;

    /** Part of another interface. For example, ae1.100. */
    case subinterface;

    /** The device's own interface in a VLAN */
    case vlan;

    case loopback;
    case tunnel;

    /** An Ethernet interface within the device */
    case internal;

    case other;
}
