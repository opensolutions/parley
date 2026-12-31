<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

use OpenSolutions\Snmp\Discovery\Discoverer;
use OpenSolutions\Snmp\Exception\NoSuchInterfaceException;
use OpenSolutions\Snmp\Exception\NoSuchRowException;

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
        get => $this->discoverer->system();
    }

    public Engine $engine {
        get => $this->discoverer->engine();
    }

    /** @var array<int, NetworkInterface> By ifIndex. Those that we have so far. */
    private array $interfaces = [];

    private bool $hasAllInterfaces = false;

    /** @internal Use Client::device() */
    public function __construct(private readonly Discoverer $discoverer)
    {
    }

    /**
     * @return array<int, NetworkInterface> By ifIndex
     */
    public function interfaces(): array
    {
        if (!$this->hasAllInterfaces) {
            $all = [];
            foreach ($this->discoverer->interfaces() as $ifIndex => $row) {
                $all[$ifIndex] = $this->interfaces[$ifIndex] ??= new NetworkInterface($this, $this->discoverer, $row);
            }
            $this->interfaces = $all;
            $this->hasAllInterfaces = true;
        }

        return $this->interfaces;
    }

    /**
     * One interface. Unless you already have them all, this only requests the values of this one.
     *
     * @param int|string $interface The ifIndex or the name
     * @throws NoSuchInterfaceException
     */
    public function interface(int|string $interface): NetworkInterface
    {
        $ifIndex = is_int($interface) ? $interface : $this->discoverer->names()[$interface] ?? null;

        if ($ifIndex !== null && isset($this->interfaces[$ifIndex])) {
            return $this->interfaces[$ifIndex];
        }

        if ($ifIndex !== null && !$this->hasAllInterfaces) {
            try {
                return $this->interfaces[$ifIndex] = new NetworkInterface($this, $this->discoverer, $this->discoverer->interface($ifIndex));
            } catch (NoSuchRowException) {
            }
        }

        throw new NoSuchInterfaceException("There is no interface $interface");
    }

    /**
     * @return array<int, NetworkInterface> Those which are LAGs, by ifIndex
     */
    public function lags(): array
    {
        return array_map($this->linked(...), array_combine(
            array_keys($this->discoverer->lags()),
            array_keys($this->discoverer->lags()),
        ));
    }

    /**
     * An interface which another refers to. Whatever is used of these is requested for all interfaces at once.
     *
     * @internal
     */
    public function linked(int $ifIndex): NetworkInterface
    {
        return $this->interfaces[$ifIndex] ??= new NetworkInterface(
            $this,
            $this->discoverer,
            $this->discoverer->interfaces()->row($ifIndex),
        );
    }
}
