<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Device;

use OpenSolutions\Snmp\Mib\IanaMauMib\IANAifJackType;
use OpenSolutions\Snmp\Mib\IanaMauMib\IANAifMauMediaAvailable;
use OpenSolutions\Snmp\Mib\MauMib\IfJackEntry;
use OpenSolutions\Snmp\Mib\MauMib\IfMauAutoNegAdminStatus;
use OpenSolutions\Snmp\Mib\MauMib\IfMauAutoNegEntry;
use OpenSolutions\Snmp\Mib\MauMib\IfMauEntry;
use OpenSolutions\Snmp\Mib\MauMib\IfMauStatus;
use OpenSolutions\Snmp\Mib\Table;
use OpenSolutions\Snmp\Transport\Transport;

/**
 * The type of port or transceiver that an interface has. MAU-MIB calls this a medium attachment unit (MAU).
 */
final class Media
{
    /** For example: 10GBASE-LR. Null if there is none, or if we do not know it in which case see $rawType. */
    public ?string $type {
        get => $this->rawType === null ? null : MediaType::name($this->rawType);
    }

    /** As returned by the device, which is usually an OID. Null if there is none. */
    public ?string $rawType {
        get => in_array($this->mau->type, ['0.0', '0', ''], true) ? null : $this->mau->type;
    }

    public ?IfMauStatus $status {
        get => $this->mau->status;
    }

    /** Whether there is a link and, if not, perhaps why */
    public ?IANAifMauMediaAvailable $available {
        get => $this->mau->mediaAvailable;
    }

    /** The type of connector */
    public ?IANAifJackType $jack {
        get => $this->jackEntry->type;
    }

    public ?bool $autoNegotiationSupported {
        get => $this->mau->autoNegSupported;
    }

    public ?bool $autoNegotiationEnabled {
        get => match ($this->autoNeg->adminStatus) {
            IfMauAutoNegAdminStatus::enabled => true,
            IfMauAutoNegAdminStatus::disabled => false,
            null => null,
        };
    }

    private function __construct(
        private readonly IfMauEntry $mau,
        private readonly IfJackEntry $jackEntry,
        private readonly IfMauAutoNegEntry $autoNeg,
    ) {
    }

    /**
     * @return array<int, self> By ifIndex
     * @internal
     */
    public static function all(Transport $transport, ?int $ifIndex = null): array
    {
        $only = (string) $ifIndex;
        $jacks = new Table($transport, IfJackEntry::class, $only);
        $autoNeg = new Table($transport, IfMauAutoNegEntry::class, $only);

        $media = [];
        foreach (new Table($transport, IfMauEntry::class, $only) as $index => $mau) {
            // an interface can have more than one in theory. The first is the interesting one.
            $media[$mau->ifIndex] ??= new self($mau, $jacks->row("$index.1"), $autoNeg->row($index));
        }

        return $media;
    }
}
