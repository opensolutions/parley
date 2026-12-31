<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

use OpenSolutions\Parley\Exception\NoSuchInterfaceException;

/**
 * A switch, router, etc.
 *
 * Everything is requested from the device when you first use it, and is then kept. For new values, get the device again from
 * the client.
 */
final class Device
{
    /** Usually the host name */
    public ?string $name {
        get => $this->system->name;
    }

    public System $system {
        get => $this->source->system();
    }

    /** What it is: vendor, model, software version, serial number, etc. */
    public Platform $platform {
        get => $this->source->platform();
    }

    /** By ifIndex */
    public InterfaceCollection $interfaces {
        get {
            if ($this->all === null) {
                $all = [];
                foreach ($this->source->interfaces($this) as $ifIndex => $interface) {
                    $all[$ifIndex] = $this->known[$ifIndex] ?? $interface;
                }
                $this->all = new InterfaceCollection($all);
            }

            return $this->all;
        }
    }

    /** Those interfaces which are LAGs, by ifIndex */
    public InterfaceCollection $lags {
        get => $this->collect(array_keys($this->source->lags()));
    }

    /**
     * Ports which are configured to be in a LAG but are not, by ifIndex. For example, as the other end is not set up for it. Only
     * for LAGs which use LACP.
     */
    public InterfaceCollection $unattachedLagPorts {
        get => $this->collect($this->source->unattached());
    }

    /** @var array<int, Vlan> By VLAN ID */
    public array $vlans {
        get => $this->source->vlans($this);
    }

    /**
     * The MAC addresses that a switch has learned, or has been given, and where they are. This can be very big. For just one VLAN
     * see macTableFor().
     *
     * @var list<MacTableEntry>
     */
    public array $macTable {
        get => $this->source->macTable($this);
    }

    /**
     * The MAC addresses of the IP addresses that the device itself has been talking to, both IPv4 and IPv6
     *
     * @var list<ArpEntry>
     */
    public array $arpTable {
        get => $this->source->arpTable($this);
    }

    /** Null if the device does not have spanning tree, or does not say */
    public ?SpanningTree $spanningTree {
        get => $this->source->spanningTree($this);
    }

    /** Temperatures, fans, power supplies, processors, memory, alarms and hardware tables */
    public Health $health {
        get => $this->source->health();
    }

    /** Null if the device does not have BGP, or does not say */
    public ?Bgp $bgp {
        get => $this->source->bgp();
    }

    /** Null if the device does not say */
    public ?ConfigChange $lastConfigChange {
        get => $this->source->lastConfigChange();
    }

    /** @var array<int, NetworkInterface|null> By ifIndex. Those requested on their own, or null if there is no such interface. */
    private array $known = [];

    private ?InterfaceCollection $all = null;

    /** @internal Use Client::device() */
    public function __construct(private readonly DeviceSource $source)
    {
    }

    /**
     * One interface. Unless you already have them all, this only requests the values of this one.
     *
     * @param int|string $interface The ifIndex or the name
     * @throws NoSuchInterfaceException See findInterface() if it might not exist
     */
    public function interface(int|string $interface): NetworkInterface
    {
        return $this->findInterface($interface) ?? throw new NoSuchInterfaceException("There is no interface $interface");
    }

    /**
     * As interface(), but null if there is no such interface
     *
     * @param int|string $interface The ifIndex or the name
     */
    public function findInterface(int|string $interface): ?NetworkInterface
    {
        $ifIndex = is_int($interface) ? $interface : $this->source->names()[$interface] ?? null;

        if ($ifIndex === null) {
            return null;
        }

        if ($this->all !== null) {
            return $this->all[$ifIndex];
        }

        if (!array_key_exists($ifIndex, $this->known)) {
            $this->known[$ifIndex] = $this->source->interface($this, $ifIndex);
        }

        return $this->known[$ifIndex];
    }

    /**
     * The MAC addresses in one VLAN. This is quicker than getting all of them, as most devices can be asked for just these.
     *
     * Some devices do not say which VLAN an address is in, and so their entries are also here. Those have null as the VLAN.
     *
     * With Cisco this can throw a TimeoutException if there is no such VLAN, as it does not then answer.
     *
     * @return list<MacTableEntry>
     */
    public function macTableFor(int $vlan): array
    {
        return $this->source->macTable($this, $vlan);
    }

    /**
     * Everything that we can see is wrong: failed hardware, alarms, temperatures, hardware tables which are nearly full, ports which
     * the device has disabled, transceivers outside of their limits, LAGs with ports missing, half duplex and BGP sessions which are
     * down. Anything that is shut down in the device's config is left out.
     *
     * A port which is down is not here unless it is part of a LAG, as we do not know if it should be up. For those see
     * $interfaces->enabled(). This needs a lot from the device, and so can be slow.
     *
     * @return list<Problem>
     */
    public function problems(): array
    {
        return Problems::find($this);
    }

    /**
     * An interface which another refers to. Whatever is used of these is requested for all interfaces at once.
     *
     * @internal
     */
    public function linked(int $ifIndex): ?NetworkInterface
    {
        return $this->interfaces[$ifIndex];
    }

    /**
     * Interfaces which another refers to, less any which do not exist
     *
     * @param list<int> $ifIndexes
     * @internal
     */
    public function collect(array $ifIndexes): InterfaceCollection
    {
        return new InterfaceCollection(array_filter(array_map($this->linked(...), array_combine($ifIndexes, $ifIndexes))));
    }
}
