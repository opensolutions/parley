<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Device;
use Parley\Network\VirtualRouter;
use Parley\Network\VirtualRouterState;
use Parley\Snmp\Client;

/**
 * VRRP, for which there is a MIB for version 2 and another for both of them, and Cisco's HSRP
 *
 * @internal
 */
final class VirtualRouters
{
    private const array STATES = [
        'initialize' => VirtualRouterState::Down,
        'backup' => VirtualRouterState::Backup,
        'master' => VirtualRouterState::Active,
    ];

    /**
     * @return list<VirtualRouter>
     */
    public static function find(Client $client, Discoverer $discoverer, Device $device): array
    {
        return [
            // a device can have the same ones in both
            ...self::new($client, $device) ?: self::old($client, $device),
            ...$discoverer->isFrom(Discoverer::CISCO) ? self::hsrp($client, $device) : [],
        ];
    }

    /**
     * @return list<VirtualRouter>
     */
    private static function new(Client $client, Device $device): array
    {
        $mib = $client->mibs()->vrrpv3Mib();
        $addresses = null;
        $routers = [];
        foreach ($mib->vrrpv3OperationsTable()->valid('operationsStatus') as $index => $row) {
            if ($addresses === null) {
                $addresses = [];
                foreach ($mib->vrrpv3AssociatedIpAddrTable()->valid('rowStatus') as $address) {
                    $router = "$address->ifIndex.$address->vrrpv3OperationsVrId.$address->vrrpv3OperationsInetAddrType";
                    $addresses[$router][] = Address::ip($address->address);
                }
            }

            $routers[] = new VirtualRouter(
                $row->operationsVrId,
                'VRRP',
                self::STATES[$row->operationsStatus->name ?? ''] ?? null,
                array_values(array_filter($addresses[$index] ?? [])),
                $device->linked($row->ifIndex),
                $row->operationsPriority,
                self::address(Address::ip($row->operationsMasterIpAddr)),
            );
        }

        return $routers;
    }

    /**
     * @return list<VirtualRouter>
     */
    private static function old(Client $client, Device $device): array
    {
        $mib = $client->mibs()->vrrpMib();
        $addresses = null;
        $routers = [];
        foreach ($mib->vrrpOperTable()->valid('state') as $index => $row) {
            if ($addresses === null) {
                $addresses = [];
                foreach ($mib->vrrpAssoIpAddrTable()->valid('addrRowStatus') as $address) {
                    $addresses["$address->ifIndex.$address->vrrpOperVrId"][] = $address->addr;
                }
            }

            $routers[] = new VirtualRouter(
                $row->vrId,
                'VRRP',
                self::STATES[$row->state->name ?? ''] ?? null,
                $addresses[$index] ?? [],
                $device->linked($row->ifIndex),
                $row->priority,
                self::address($row->masterIpAddr),
            );
        }

        return $routers;
    }

    /**
     * @return list<VirtualRouter>
     */
    private static function hsrp(Client $client, Device $device): array
    {
        $routers = [];
        foreach ($client->mibs()->ciscoHsrpMib()->cHsrpGrpTable()->valid('standbyState') as $row) {
            $routers[] = new VirtualRouter(
                $row->number,
                'HSRP',
                match ($row->standbyState?->name) {
                    'active' => VirtualRouterState::Active,
                    // only one is standby, and any others are listening in case both of those are lost
                    'standby', 'listen', 'speak' => VirtualRouterState::Backup,
                    'initial', 'learn' => VirtualRouterState::Down,
                    default => null,
                },
                array_values(array_filter([self::address($row->virtualIpAddr)])),
                $device->linked($row->ifIndex),
                $row->priority,
                self::address($row->activeRouter),
            );
        }

        return $routers;
    }

    private static function address(?string $address): ?string
    {
        return in_array($address, ['', '0.0.0.0', '::'], true) ? null : $address;
    }
}
