<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\AdminStatus;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\InterfaceKind;
use OpenSolutions\Parley\Network\Media;
use OpenSolutions\Parley\Network\NetworkInterface;
use OpenSolutions\Parley\Network\OperStatus;
use OpenSolutions\Parley\Network\Transceiver;
use OpenSolutions\Parley\Snmp\Mib\IfMib\IfEntry;

/**
 * An interface from IF-MIB, and whatever else the discoverer can find out about it
 *
 * @internal
 */
final class SnmpInterface extends NetworkInterface
{
    public int $ifIndex {
        get => $this->mib->index;
    }

    public ?string $name {
        get => $this->mib->name ?? $this->mib->descr;
    }

    public ?string $descr {
        get => $this->mib->descr;
    }

    public ?string $alias {
        get => $this->mib->alias;
    }

    public InterfaceKind $kind {
        get => $this->discoverer->kind($this->mib);
    }

    public ?int $type {
        // not from the enum, as that does not have those which are newer than our copy of the MIB
        get {
            $type = $this->mib->raw('type');

            return $type === null ? null : (int) $type;
        }
    }

    public ?AdminStatus $adminStatus {
        get => AdminStatus::tryFrom($this->mib->adminStatus->name ?? '');
    }

    public ?OperStatus $operStatus {
        get => OperStatus::tryFrom($this->mib->operStatus->name ?? '');
    }

    public ?\DateTimeImmutable $lastChange {
        get => $this->discoverer->time($this->mib->lastChange);
    }

    public ?int $speed {
        get => $this->mib->highSpeed ?? ($this->mib->speed === null ? null : intdiv($this->mib->speed, 1_000_000));
    }

    public ?int $mtu {
        get => $this->mib->mtu;
    }

    public ?string $macAddress {
        get => (string) $this->mib->physAddress ?: null;
    }

    public int|string|null $inOctets {
        get => $this->mib->hcInOctets ?? $this->mib->inOctets;
    }

    public int|string|null $outOctets {
        get => $this->mib->hcOutOctets ?? $this->mib->outOctets;
    }

    public int|string|null $inUnicastPackets {
        get => $this->mib->hcInUcastPkts ?? $this->mib->inUcastPkts;
    }

    public int|string|null $outUnicastPackets {
        get => $this->mib->hcOutUcastPkts ?? $this->mib->outUcastPkts;
    }

    public int|string|null $inMulticastPackets {
        get => $this->mib->hcInMulticastPkts ?? $this->mib->inMulticastPkts;
    }

    public int|string|null $outMulticastPackets {
        get => $this->mib->hcOutMulticastPkts ?? $this->mib->outMulticastPkts;
    }

    public int|string|null $inBroadcastPackets {
        get => $this->mib->hcInBroadcastPkts ?? $this->mib->inBroadcastPkts;
    }

    public int|string|null $outBroadcastPackets {
        get => $this->mib->hcOutBroadcastPkts ?? $this->mib->outBroadcastPkts;
    }

    public ?int $inErrors {
        get => $this->mib->inErrors;
    }

    public ?int $outErrors {
        get => $this->mib->outErrors;
    }

    public ?int $inDiscards {
        get => $this->mib->inDiscards;
    }

    public int|string|null $outDiscards {
        get => $this->discoverer->outDiscards($this->mib);
    }

    public ?Media $media {
        get => $this->discoverer->media($this->mib);
    }

    public ?Transceiver $transceiver {
        get => $this->discoverer->transceiver($this->mib);
    }

    public ?bool $canHaveTransceiver {
        get => $this->discoverer->canHaveTransceiver($this->mib);
    }

    public function __construct(Device $device, private readonly Discoverer $discoverer, private readonly IfEntry $mib)
    {
        parent::__construct($device, $discoverer);
    }
}
