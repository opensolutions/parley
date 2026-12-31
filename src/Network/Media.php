<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * The type of port or transceiver that an interface has. Many devices only have the type.
 */
interface Media
{
    /** For example: 10GBASE-LR. Null if there is none, or if we do not know it in which case see $rawType. */
    public ?string $type { get; }

    /** What the device calls it. With SNMP this can be an OID. Null if there is none. */
    public ?string $rawType { get; }

    public ?MediaStatus $status { get; }

    /** Whether there is a link and, if not, perhaps why */
    public ?MediaAvailability $available { get; }

    /** The type of connector */
    public ?Jack $jack { get; }

    public ?bool $autoNegotiationSupported { get; }

    public ?bool $autoNegotiationEnabled { get; }
}
