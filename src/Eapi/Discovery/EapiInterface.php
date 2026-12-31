<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Discovery;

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

/**
 * An interface from: show interfaces
 *
 * @internal
 */
final class EapiInterface extends NetworkInterface
{
    public ?string $descr {
        get => $this->name;
    }

    public ?string $alias {
        get => $this->output['description'] ?? '';
    }

    public InterfaceKind $kind {
        get => match (true) {
            isset($this->discoverer->parents()[$this->ifIndex]) => InterfaceKind::Subinterface,
            default => match ($this->output['hardware'] ?? null) {
                'ethernet' => InterfaceKind::Physical,
                'portChannel' => InterfaceKind::Lag,
                'loopback' => InterfaceKind::Loopback,
                'vlan' => InterfaceKind::Vlan,
                'vxlan', 'tunnel', 'greTunnel' => InterfaceKind::Tunnel,
                default => str_starts_with((string) $this->name, 'Tunnel') ? InterfaceKind::Tunnel : InterfaceKind::Other,
            },
        };
    }

    /** What it has for these with SNMP */
    public ?int $type {
        get => match ($this->kind) {
            InterfaceKind::Physical => 6,
            InterfaceKind::Lag => 161,
            InterfaceKind::Loopback => 24,
            InterfaceKind::Tunnel => ($this->output['hardware'] ?? null) === 'vxlan' ? 1 : null,
            default => null,
        };
    }

    public ?AdminStatus $adminStatus {
        get => match ($this->output['interfaceStatus'] ?? null) {
            null => null,
            'disabled' => AdminStatus::Down,
            default => AdminStatus::Up,
        };
    }

    public ?OperStatus $operStatus {
        get => OperStatus::tryFrom($this->output['lineProtocolStatus'] ?? '');
    }

    public ?\DateTimeImmutable $lastChange {
        get {
            $time = $this->output['lastStatusChangeTimestamp'] ?? null;

            return $time === null
                ? null
                : new \DateTimeImmutable('@' . (int) round($time))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        }
    }

    public ?int $speed {
        get => isset($this->output['bandwidth']) ? intdiv($this->output['bandwidth'], 1_000_000) : null;
    }

    public ?int $mtu {
        get => $this->output['mtu'] ?? null;
    }

    public ?string $macAddress {
        get => isset($this->output['physicalAddress']) ? Discoverer::mac($this->output['physicalAddress']) : null;
    }

    public int|string|null $inOctets {
        get => $this->output['interfaceCounters']['inOctets'] ?? null;
    }

    public int|string|null $outOctets {
        get => $this->output['interfaceCounters']['outOctets'] ?? null;
    }

    public int|string|null $inUnicastPackets {
        get => $this->output['interfaceCounters']['inUcastPkts'] ?? null;
    }

    public int|string|null $outUnicastPackets {
        get => $this->output['interfaceCounters']['outUcastPkts'] ?? null;
    }

    public int|string|null $inMulticastPackets {
        get => $this->output['interfaceCounters']['inMulticastPkts'] ?? null;
    }

    public int|string|null $outMulticastPackets {
        get => $this->output['interfaceCounters']['outMulticastPkts'] ?? null;
    }

    public int|string|null $inBroadcastPackets {
        get => $this->output['interfaceCounters']['inBroadcastPkts'] ?? null;
    }

    public int|string|null $outBroadcastPackets {
        get => $this->output['interfaceCounters']['outBroadcastPkts'] ?? null;
    }

    public int|string|null $inErrors {
        get => $this->output['interfaceCounters']['totalInErrors'] ?? null;
    }

    public int|string|null $outErrors {
        get => $this->output['interfaceCounters']['totalOutErrors'] ?? null;
    }

    public int|string|null $inDiscards {
        get => $this->output['interfaceCounters']['inDiscards'] ?? null;
    }

    public int|string|null $outDiscards {
        get => $this->output['interfaceCounters']['outDiscards'] ?? null;
    }

    public Counters $counters {
        get => new Counters(
            // when the device last looked, as it does not do so every time that it is asked
            $this->output['interfaceCounters']['counterRefreshTime'] ?? $this->readAt,
            $this->discoverer->startedAt(),
            // someone can clear these, which does not change those of SNMP
            isset($this->output['interfaceCounters']['lastClear']) ? (int) $this->output['interfaceCounters']['lastClear'] : null,
            $this->speed,
            true,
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
        get {
            $in = $this->output['interfaceCounters']['inputErrorsDetail'] ?? null;

            return $in === null ? null : new ErrorDetail(
                $in['fcsErrors'] ?? null,
                $in['alignmentErrors'] ?? null,
                $in['symbolErrors'] ?? null,
                $in['giantFrames'] ?? null,
                $this->output['interfaceCounters']['outputErrorsDetail']['lateCollisions'] ?? null,
            );
        }
    }

    public array $queues {
        get => $this->discoverer->queues()[$this->ifIndex] ?? [];
    }

    public ?Duplex $duplex {
        get => match ($this->output['duplex'] ?? null) {
            'duplexFull' => Duplex::Full,
            'duplexHalf' => Duplex::Half,
            default => null,
        };
    }

    public ?int $statusChanges {
        get => $this->output['interfaceCounters']['linkStatusChanges'] ?? null;
    }

    public ?string $errorDisabledReason {
        get => $this->discoverer->errorDisabledReason((string) $this->name);
    }

    public ?Lacp $lacp {
        get => $this->discoverer->lacp()[$this->ifIndex] ?? null;
    }

    public ?Media $media {
        get => $this->discoverer->media((string) $this->name);
    }

    public ?Transceiver $transceiver {
        get => $this->discoverer->transceivers()[$this->ifIndex] ?? null;
    }

    public ?bool $canHaveTransceiver {
        get => match (true) {
            $this->kind !== InterfaceKind::Physical => false,
            $this->transceiver !== null, $this->media !== null && $this->media->rawType === null => true,
            default => null,
        };
    }

    private readonly float $readAt;

    /**
     * @param array<string, mixed> $output
     */
    public function __construct(
        Device $device,
        private readonly Discoverer $discoverer,
        public readonly int $ifIndex,
        public readonly ?string $name,
        private readonly array $output,
    ) {
        $this->readAt = microtime(true);
        parent::__construct($device, $discoverer);
    }
}
