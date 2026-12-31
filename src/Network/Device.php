<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

use OpenSolutions\Snmp\Exception\NoSuchInterfaceException;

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
