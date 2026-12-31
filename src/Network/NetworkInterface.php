<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

use OpenSolutions\Snmp\Discovery\Discoverer;
use OpenSolutions\Snmp\Mib\IANAifTypeMib\IANAifType;
use OpenSolutions\Snmp\Mib\IfMib\IfAdminStatus;
use OpenSolutions\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Snmp\Mib\IfMib\IfOperStatus;
use OpenSolutions\Snmp\Type\PhysAddress;
use OpenSolutions\Snmp\Type\TimeTicks;

/**
 * An interface on a device, whether physical or virtual. Anything that the device does not have is null.
 *
 * Counters are 64 bit if the device has them, and otherwise 32 bit which can wrap in seconds. Those over PHP_INT_MAX are
 * numeric strings.
 */
final class NetworkInterface
{
    public int $ifIndex {
        get => $this->mib->index;
    }

    /** For example: xe-0/0/1 */
    public ?string $name {
        get => $this->mib->name ?? $this->mib->descr;
    }

    /** What the device calls it, which is often a longer version of the name. What you have called it is the alias. */
    public ?string $descr {
        get => $this->mib->descr;
    }

    /** The description from the device's config */
    public ?string $alias {
        get => $this->mib->alias;
    }

    public InterfaceKind $kind {
        get => $this->discoverer->kind($this->mib);
    }

    /** What type the device says it is. See $kind for what it really is. */
    public ?IANAifType $type {
        get => $this->mib->type;
    }

    public ?IfAdminStatus $adminStatus {
        get => $this->mib->adminStatus;
    }

    public ?IfOperStatus $operStatus {
        get => $this->mib->operStatus;
    }

    /** The system uptime when it last went up or down */
    public ?TimeTicks $lastChange {
        get => $this->mib->lastChange;
    }

    /** In Mbps */
    public ?int $speed {
        get => $this->mib->highSpeed ?? ($this->mib->speed === null ? null : intdiv($this->mib->speed, 1_000_000));
    }

    public ?int $mtu {
        get => $this->mib->mtu;
    }

    public ?PhysAddress $macAddress {
        get => $this->mib->physAddress;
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

    public ?int $outDiscards {
        get => $this->mib->outDiscards;
    }

    /** The LAG that this is a member of. On some devices (Extreme), this is the LAG's first member and so can be itself. */
    public ?self $lag {
        get {
            foreach ($this->discoverer->lags() as $lag => $members) {
                if (in_array($this->ifIndex, $members, true)) {
                    return $this->device->linked($lag);
                }
            }

            return null;
        }
    }

    /** @var array<int, self> If this is a LAG, its members by ifIndex. With LACP, just those which are attached. */
    public array $members {
        get => $this->linked($this->discoverer->lags()[$this->ifIndex] ?? []);
    }

    /** If this is a subinterface, what it is part of. For example, ae1 for ae1.100. */
    public ?self $parent {
        get {
            $parent = $this->discoverer->parents()[$this->ifIndex] ?? null;

            return $parent === null ? null : $this->device->linked($parent);
        }
    }

    /** @var array<int, self> By ifIndex */
    public array $subinterfaces {
        get => $this->linked(array_keys($this->discoverer->parents(), $this->ifIndex, true));
    }

    /** The type of port or transceiver, if the device says */
    public ?Media $media {
        get => $this->discoverer->media($this->mib);
    }

    /** Including light levels. This can be slow, as with many devices we have to request those of every interface. */
    public ?Transceiver $transceiver {
        get => $this->discoverer->transceiver($this->mib);
    }

    /** Null if we do not know, as many devices do not list empty slots */
    public ?bool $canHaveTransceiver {
        get => $this->discoverer->canHaveTransceiver($this->mib);
    }

    /**
     * @param IfEntry $mib Everything that IF-MIB has on this interface, using the names from there
     * @internal Use Device::interface() or interfaces()
     */
    public function __construct(
        public readonly Device $device,
        private readonly Discoverer $discoverer,
        public readonly IfEntry $mib,
    ) {
    }

    public function isPhysical(): bool
    {
        return $this->kind === InterfaceKind::physical;
    }

    public function isLag(): bool
    {
        return isset($this->discoverer->lags()[$this->ifIndex]);
    }

    /**
     * @param list<int> $ifIndexes
     * @return array<int, self> By ifIndex
     */
    private function linked(array $ifIndexes): array
    {
        return array_map($this->device->linked(...), array_combine($ifIndexes, $ifIndexes));
    }
}
