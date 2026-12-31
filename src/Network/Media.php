<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

use OpenSolutions\Snmp\Mib\IanaMauMib\IANAifJackType;
use OpenSolutions\Snmp\Mib\IanaMauMib\IANAifMauMediaAvailable;
use OpenSolutions\Snmp\Mib\MauMib\IfMauStatus;

/**
 * The type of port or transceiver that an interface has. Many devices only have the type.
 */
interface Media
{
    /** For example: 10GBASE-LR. Null if there is none, or if we do not know it in which case see $rawType. */
    public ?string $type { get; }

    /** As returned by the device, which can be an OID. Null if there is none. */
    public ?string $rawType { get; }

    public ?IfMauStatus $status { get; }

    /** Whether there is a link and, if not, perhaps why */
    public ?IANAifMauMediaAvailable $available { get; }

    /** The type of connector */
    public ?IANAifJackType $jack { get; }

    public ?bool $autoNegotiationSupported { get; }

    public ?bool $autoNegotiationEnabled { get; }
}
