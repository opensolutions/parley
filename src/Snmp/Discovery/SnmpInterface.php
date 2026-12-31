<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\AdminStatus;
use OpenSolutions\Parley\Network\Counters;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\Duplex;
use OpenSolutions\Parley\Network\ErrorDetail;
use OpenSolutions\Parley\Network\InterfaceKind;
use OpenSolutions\Parley\Network\Lacp;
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
        get {
            $this->readAt();

            return $this->mib->hcInOctets ?? $this->mib->inOctets;
        }
    }

    public int|string|null $outOctets {
        get {
            $this->readAt();

            return $this->mib->hcOutOctets ?? $this->mib->outOctets;
        }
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

    public Counters $counters {
        get => new Counters(
            $this->readAt(),
            $this->discoverer->startedAt(),
            $this->mib->counterDiscontinuityTime?->ticks,
            $this->speed,
            $this->mib->hcInOctets !== null,
            $this->inOctets,
            $this->outOctets,
            $this->inUnicastPackets,
            $this->outUnicastPackets,
            $this->inMulticastPackets,
            $this->outMulticastPackets,
            $this->inBroadcastPackets,
            $this->outBroadcastPackets,
            $this->inErrors,
            $this->outErrors,
            $this->inDiscards,
            $this->outDiscards,
        );
    }

    public ?ErrorDetail $errorDetail {
        get => $this->discoverer->portDetails()->errors($this->ifIndex);
    }

    public array $queues {
        get => $this->discoverer->queues()[$this->ifIndex] ?? [];
    }

    public ?Duplex $duplex {
        get => $this->discoverer->portDetails()->duplex($this->ifIndex);
    }

    public ?int $statusChanges {
        get => $this->discoverer->portDetails()->statusChanges($this->ifIndex);
    }

    public ?string $errorDisabledReason {
        get => $this->discoverer->portDetails()->errorDisabledReason($this->ifIndex);
    }

    public ?Lacp $lacp {
        get => $this->discoverer->lacp()[$this->ifIndex] ?? null;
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

    /**
     * @param float|null $readAt When the values were requested, as a Unix time. Null if this is a row of the whole table, as each of
     *                           its columns is only requested when it is used.
     */
    public function __construct(
        Device $device,
        private readonly Discoverer $discoverer,
        private readonly IfEntry $mib,
        private readonly ?float $readAt = null,
    ) {
        parent::__construct($device, $discoverer);
    }

    /** Has to be called before the first counter is used, as those of the whole table are requested then */
    private function readAt(): float
    {
        return $this->readAt ?? $this->discoverer->countersReadAt();
    }
}
