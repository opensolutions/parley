<?php

declare(strict_types=1);

namespace Parley\Network;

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

    /**
     * @return array<int, int|null> Ports which are configured to be in a LAG but are not, and the LAG if the device says, all by ifIndex
     */
    public function unattached(): array;

    /**
     * @return array<int, list<Neighbour>> By ifIndex
     */
    public function neighbours(): array;

    /**
     * @return array<int, Vlan> By VLAN ID
     */
    public function vlans(Device $device): array;

    /**
     * @param int|null $vlan Just this one, and those where the device does not say which it is. Null is all of them.
     * @return list<MacTableEntry>
     */
    public function macTable(Device $device, ?int $vlan = null): array;

    /**
     * @return list<ArpEntry>
     */
    public function arpTable(Device $device): array;

    /**
     * @return array<int, list<IpAddress>> By ifIndex
     */
    public function ipAddresses(): array;

    /**
     * Null if the device does not have spanning tree, or does not say
     */
    public function spanningTree(Device $device): ?SpanningTree;

    public function health(): Health;

    /**
     * Null if the device does not say
     */
    public function lastConfigChange(): ?ConfigChange;

    /**
     * Null if the device does not have BGP, or does not say
     */
    public function bgp(): ?Bgp;

    /**
     * @return list<InventoryItem>
     */
    public function inventory(Device $device): array;

    /**
     * Null if the device does not have OSPF, or does not say
     */
    public function ospf(Device $device): ?Ospf;

    /**
     * Null if the device does not have IS-IS, or does not say
     */
    public function isis(Device $device): ?Isis;

    /**
     * @return list<BfdSession>
     */
    public function bfdSessions(Device $device): array;

    /**
     * @return list<VirtualRouter>
     */
    public function virtualRouters(Device $device): array;

    /**
     * Null if the device is not a stack, or does not say
     */
    public function stack(): ?Stack;

    /**
     * Null if the device does not have MLAG, or does not say
     */
    public function mlag(Device $device): ?Mlag;

    /**
     * Null if the device does not say
     */
    public function routeCount(): ?RouteCount;
}
