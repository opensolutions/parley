<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

/**
 * Where a Device gets everything from. There is one of these for each protocol that we can ask a device with.
 *
 * Interfaces are identified by their ifIndex, whatever the protocol. Implementations should only request something from the
 * device when it is first used, and keep it.
 *
 * @internal
 */
interface DeviceSource
{
    public function system(): System;

    public function platform(): Platform;

    /**
     * @return array<int, NetworkInterface> All of them, by ifIndex
     */
    public function interfaces(Device $device): array;

    /**
     * Just one interface, preferably without requesting the others. Null if it does not exist.
     */
    public function interface(Device $device, int $ifIndex): ?NetworkInterface;

    /**
     * @return array<string, int> The ifIndex by each name that an interface can be found with
     */
    public function names(): array;

    /**
     * @return array<int, int> What each subinterface is part of, all by ifIndex
     */
    public function parents(): array;

    /**
     * @return array<int, list<int>> The members of each LAG, including LAGs with none, all by ifIndex
     */
    public function lags(): array;
}
