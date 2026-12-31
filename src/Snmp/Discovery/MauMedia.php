<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\Jack;
use OpenSolutions\Parley\Network\Media;
use OpenSolutions\Parley\Network\MediaAvailability;
use OpenSolutions\Parley\Network\MediaStatus;
use OpenSolutions\Parley\Snmp\Mib\MauMib\IfJackEntry;
use OpenSolutions\Parley\Snmp\Mib\MauMib\IfMauAutoNegAdminStatus;
use OpenSolutions\Parley\Snmp\Mib\MauMib\IfMauAutoNegEntry;
use OpenSolutions\Parley\Snmp\Mib\MauMib\IfMauEntry;

/**
 * From MAU-MIB, where a medium attachment unit (MAU) is a transceiver or fixed port
 *
 * @internal
 */
final class MauMedia implements Media
{
    public ?string $type {
        get => $this->rawType === null ? null : MediaType::name($this->rawType);
    }

    public ?string $rawType {
        get => in_array($this->mau->type, ['0.0', '0', ''], true) ? null : $this->mau->type;
    }

    public ?MediaStatus $status {
        get => MediaStatus::tryFrom($this->mau->status->name ?? '');
    }

    public ?MediaAvailability $available {
        get => MediaAvailability::tryFrom($this->mau->mediaAvailable->name ?? '');
    }

    public ?Jack $jack {
        get => Jack::tryFrom($this->jackEntry->type->name ?? '');
    }

    public ?bool $autoNegotiationSupported {
        get => $this->mau->autoNegSupported;
    }

    public ?bool $autoNegotiationEnabled {
        get => match ($this->autoNegotiation->adminStatus) {
            IfMauAutoNegAdminStatus::enabled => true,
            IfMauAutoNegAdminStatus::disabled => false,
            null => null,
        };
    }

    private function __construct(
        private readonly IfMauEntry $mau,
        private readonly IfJackEntry $jackEntry,
        private readonly IfMauAutoNegEntry $autoNegotiation,
    ) {
    }

    /**
     * An interface can have more than one MAU in theory, and so this is the first
     */
    public static function find(MauTables $tables, int $ifIndex): ?self
    {
        foreach ($tables->mau as $index => $mau) {
            if ($mau->ifIndex === $ifIndex) {
                return new self($mau, $tables->jacks->row("$index.1"), $tables->autoNegotiation->row($index));
            }
        }

        return null;
    }
}
