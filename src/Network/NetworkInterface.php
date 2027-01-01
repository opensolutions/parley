<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * An interface on a device, whether physical or virtual. Anything that the device does not have is null.
 *
 * Counters are 64 bit if the device has them, and otherwise 32 bit which can wrap in seconds. Those over PHP_INT_MAX are
 * numeric strings.
 *
 * What it says about itself is for each protocol to provide. How it relates to other interfaces is here.
 */
abstract class NetworkInterface
{
    abstract public int $ifIndex { get; }

    /** For example: xe-0/0/1 */
    abstract public ?string $name { get; }

    /** What the device calls it, which is often a longer version of the name. What you have called it is the alias. */
    abstract public ?string $descr { get; }

    /** The description from the device's config */
    abstract public ?string $alias { get; }

    /** To check for a LAG use isLag() as, on some devices (Extreme), a LAG is also a physical port and that is its kind */
    abstract public InterfaceKind $kind { get; }

    /**
     * IANA's number for the type that the device gives it. For example, 6 is Ethernet and 161 is a LAG. Vendors do not agree
     * on these, so use the kind unless you need to match the numbers themselves.
     */
    abstract public ?int $type { get; }

    abstract public ?AdminStatus $adminStatus { get; }

    abstract public ?OperStatus $operStatus { get; }

    /**
     * When it last went up or down, to within a second or so and in PHP's default timezone. Null if we do not know, such as if
     * it was before a restart.
     */
    abstract public ?\DateTimeImmutable $lastChange { get; }

    /** In Mbps */
    abstract public ?int $speed { get; }

    abstract public ?int $mtu { get; }

    /** For example: 00:1b:2c:3d:4e:5f */
    abstract public ?string $macAddress { get; }

    abstract public int|string|null $inOctets { get; }

    abstract public int|string|null $outOctets { get; }

    abstract public int|string|null $inUnicastPackets { get; }

    abstract public int|string|null $outUnicastPackets { get; }

    abstract public int|string|null $inMulticastPackets { get; }

    abstract public int|string|null $outMulticastPackets { get; }

    abstract public int|string|null $inBroadcastPackets { get; }

    abstract public int|string|null $outBroadcastPackets { get; }

    abstract public int|string|null $inErrors { get; }

    abstract public int|string|null $outErrors { get; }

    abstract public int|string|null $inDiscards { get; }

    /** On Extreme, those dropped due to congestion */
    abstract public int|string|null $outDiscards { get; }

    /** All of the above that are counted, as of one time. See this for how to get rates. */
    abstract public Counters $counters { get; }

    /** What was wrong with those in $inErrors and $outErrors. Null if the device does not say, or this is a subinterface. */
    abstract public ?ErrorDetail $errorDetail { get; }

    /** @var list<Queue> For what it sends. Empty if the device does not say. */
    abstract public array $queues { get; }

    /** Null if the device does not say, or this is a subinterface */
    abstract public ?Duplex $duplex { get; }

    /** How often it has gone up or down since the device started. Few devices say. */
    abstract public ?int $statusChanges { get; }

    /** Why the device itself has disabled this, in its own words. Null if it has not, or does not say. */
    abstract public ?string $errorDisabledReason { get; }

    /** Null if this is not a port in a LAG which uses LACP */
    abstract public ?Lacp $lacp { get; }

    /** The type of port or transceiver, if the device says */
    abstract public ?Media $media { get; }

    /** Including light levels. This can be slow, as with many devices we have to request those of every interface. */
    abstract public ?Transceiver $transceiver { get; }

    /** Null if we do not know, as many devices do not list empty slots */
    abstract public ?bool $canHaveTransceiver { get; }

    /**
     * What the alias says, if it is written as in: Core: router2 [10G] (By the east route) {CCT-1234}
     *
     * Null if it does not start with a word and a colon.
     */
    public ?Description $description {
        get => Description::parse($this->alias);
    }

    /** The LAG that this is a member of. On some devices (Extreme), this is the LAG's first member and so can be itself. */
    public ?self $lag {
        get {
            foreach ($this->source->lags() as $lag => $members) {
                if (in_array($this->ifIndex, $members, true)) {
                    return $this->device->linked($lag);
                }
            }

            return null;
        }
    }

    /**
     * The LAG that this is configured to be in, even if it is not in it now such as when it is down. Null if it is not meant to be in
     * one, or if the device does not say which.
     */
    public ?self $configuredLag {
        get {
            $lag = $this->source->unattached()[$this->ifIndex] ?? null;

            return $this->lag ?? ($lag === null ? null : $this->device->linked($lag));
        }
    }

    /** If this is a LAG, its members by ifIndex. With LACP, just those which are attached. */
    public InterfaceCollection $members {
        get => $this->device->collect($this->source->lags()[$this->ifIndex] ?? []);
    }

    /** If this is a subinterface, what it is part of. For example, ae1 for ae1.100. */
    public ?self $parent {
        get {
            $parent = $this->source->parents()[$this->ifIndex] ?? null;

            return $parent === null ? null : $this->device->linked($parent);
        }
    }

    /** By ifIndex */
    public InterfaceCollection $subinterfaces {
        get => $this->device->collect(array_keys($this->source->parents(), $this->ifIndex, true));
    }

    /**
     * What it is connected to, using LLDP and CDP. There can be a number of these if there is something in between which does not
     * support either.
     *
     * @var list<Neighbour>
     */
    public array $neighbours {
        get => $this->source->neighbours()[$this->ifIndex] ?? [];
    }

    /**
     * The MAC addresses that the device has learned here. If this is in a LAG, these are those of the LAG as that is what learns
     * them. This gets those of all interfaces: if you just need one VLAN then use Device::macTableFor().
     */
    public MacTableCollection $macTable {
        get => $this->device->macTable->onInterface($this);
    }

    /** @var list<IpAddress> Both IPv4 and IPv6 */
    public array $ipAddresses {
        get => $this->source->ipAddresses()[$this->ifIndex] ?? [];
    }

    /** The VLAN of an access port, or the native VLAN of a trunk port */
    public ?Vlan $untaggedVlan {
        get => array_find($this->source->vlans($this->device), fn (Vlan $vlan) => $vlan->isUntagged($this->ifIndex));
    }

    /** @var array<int, Vlan> By VLAN ID */
    public array $taggedVlans {
        get => array_filter($this->source->vlans($this->device), fn (Vlan $vlan) => $vlan->isTagged($this->ifIndex));
    }

    /** @internal Use Device::interface() or $interfaces */
    public function __construct(public readonly Device $device, private readonly DeviceSource $source)
    {
    }

    /** Whether it is working. See $operStatus for why not. */
    public function isUp(): bool
    {
        return $this->operStatus === OperStatus::Up;
    }

    /** Whether it is not shut down in the device's config */
    public function isEnabled(): bool
    {
        return $this->adminStatus === AdminStatus::Up;
    }

    /** Whether it is any of these. An interface can be both a LAG and a physical port. */
    public function isKind(InterfaceKind ...$kinds): bool
    {
        return in_array($this->kind, $kinds, true) || (in_array(InterfaceKind::Lag, $kinds, true) && $this->isLag());
    }

    public function isPhysical(): bool
    {
        return $this->kind === InterfaceKind::Physical;
    }

    public function isLag(): bool
    {
        return isset($this->source->lags()[$this->ifIndex]);
    }

    public function isSubinterface(): bool
    {
        return $this->kind === InterfaceKind::Subinterface;
    }

    public function isVlan(): bool
    {
        return $this->kind === InterfaceKind::Vlan;
    }

    public function isLoopback(): bool
    {
        return $this->kind === InterfaceKind::Loopback;
    }

    public function isTunnel(): bool
    {
        return $this->kind === InterfaceKind::Tunnel;
    }
}
