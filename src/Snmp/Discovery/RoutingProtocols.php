<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\BfdSession;
use Parley\Network\BfdState;
use Parley\Network\Device;
use Parley\Network\IpAddress;
use Parley\Network\Isis;
use Parley\Network\IsisAdjacency;
use Parley\Network\IsisAdjacencyCollection;
use Parley\Network\IsisState;
use Parley\Network\Ospf;
use Parley\Network\OspfNeighbour;
use Parley\Network\OspfNeighbourCollection;
use Parley\Network\OspfState;
use Parley\Network\RouteCount;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\IpForwardMib;
use Parley\Snmp\Mib\IsisMib;
use Parley\Snmp\Mib\CiscoIetfIsisMib;
use Parley\Snmp\Mib\OspfMib;
use Parley\Snmp\Mib\Ospfv3Mib;

/**
 * OSPF, IS-IS and BFD, and how many routes there are. For BGP see BgpSessions.
 *
 * @internal
 */
final class RoutingProtocols
{
    /** By their names in the MIBs, which are the same for both versions */
    private const array OSPF = [
        'down' => OspfState::Down,
        'attempt' => OspfState::Attempt,
        'init' => OspfState::Init,
        'twoWay' => OspfState::TwoWay,
        'exchangeStart' => OspfState::ExchangeStart,
        'exchange' => OspfState::Exchange,
        'loading' => OspfState::Loading,
        'full' => OspfState::Full,
    ];

    private const array ISIS = [
        'down' => IsisState::Down,
        'initializing' => IsisState::Initialising,
        'up' => IsisState::Up,
        'failed' => IsisState::Failed,
    ];

    private const array LEVELS = ['level1' => [1], 'level2' => [2], 'level1and2' => [1, 2]];

    /** Huawei's are numbers in the MIB */
    private const array BFD = [
        'adminDown' => BfdState::AdminDown,
        'down' => BfdState::Down,
        'init' => BfdState::Init,
        'up' => BfdState::Up,
        'failing' => BfdState::Down,
        0 => BfdState::AdminDown,
        1 => BfdState::Down,
        2 => BfdState::Init,
        3 => BfdState::Up,
    ];

    /** RFC 5880 */
    private const array DIAGNOSTICS = [
        1 => 'Control Detection Time Expired',
        2 => 'Echo Function Failed',
        3 => 'Neighbour Signalled Session Down',
        4 => 'Forwarding Plane Reset',
        5 => 'Path Down',
        6 => 'Concatenated Path Down',
        7 => 'Administratively Down',
        8 => 'Reverse Concatenated Path Down',
    ];

    public static function ospf(Client $client, Discoverer $discoverer, Device $device): ?Ospf
    {
        $mib = $client->mibs()->ospfMib();
        $objects = new OspfMib($client->fetch([OspfMib::OBJECTS['ospfRouterId'], OspfMib::OBJECTS['ospfAdminStat']]));
        $routerId = self::id($objects->ospfRouterId());

        $neighbours = [];
        foreach ($mib->ospfNbrTable()->valid('nbrState') as $row) {
            $ifIndex = $row->nbrAddressLessIndex ?: self::interfaceWith($discoverer, $row->nbrIpAddr);
            $neighbours[] = new OspfNeighbour(
                $row->nbrRtrId ?? '',
                $row->nbrIpAddr === '0.0.0.0' ? null : $row->nbrIpAddr,
                2,
                self::OSPF[$row->nbrState->name ?? ''] ?? null,
                $ifIndex === null ? null : $device->linked($ifIndex),
                $ifIndex === null ? null : self::area($client, $discoverer, $ifIndex),
                $row->nbrPriority,
                $row->nbrEvents,
            );
        }

        $mib = $client->mibs()->ospfv3Mib();
        $areas = null;
        foreach ($mib->ospfv3NbrTable()->valid('state') as $row) {
            $areas ??= self::areas($mib);
            $area = $areas["$row->ifIndex.$row->ifInstId"] ?? null;
            $neighbours[] = new OspfNeighbour(
                (string) long2ip($row->rtrId),
                Address::ip($row->address),
                3,
                self::OSPF[$row->state->name ?? ''] ?? null,
                $device->linked($row->ifIndex),
                $area,
                $row->priority,
                $row->events,
            );
        }

        if ($neighbours === [] && ($objects->ospfAdminStat()?->name !== 'enabled' || $routerId === null)) {
            return null;
        }

        return new Ospf($routerId, new OspfNeighbourCollection($neighbours));
    }

    public static function isis(Client $client, Discoverer $discoverer, Device $device): ?Isis
    {
        return self::standardIsis($client, $discoverer, $device)
            ?? ($discoverer->isFrom(Discoverer::CISCO) ? self::ciscoIsis($client, $discoverer, $device) : null);
    }

    /**
     * @return list<BfdSession>
     */
    public static function bfd(Client $client, Discoverer $discoverer, Device $device): array
    {
        return match (true) {
            $discoverer->isFrom(Discoverer::CISCO) => self::ciscoBfd($client, $discoverer, $device),
            $discoverer->isFrom(Discoverer::HUAWEI) => self::huaweiBfd($client, $device),
            $discoverer->isFrom(Discoverer::JUNIPER) => self::juniperBfd($client, $discoverer, $device),
            $discoverer->isFrom(Discoverer::NOKIA) => self::nokiaBfd($client, $discoverer),
            default => [],
        } ?: self::standardBfd($client, $discoverer, $device);
    }

    public static function routes(Client $client): ?RouteCount
    {
        $mib = new IpForwardMib($client->fetch(IpForwardMib::OBJECTS));
        $total = $mib->inetCidrRouteNumber();
        $ipv4 = $mib->ipCidrRouteNumber();

        // the newer of these has both, but some only have the older one. A few have the newer one but leave it as zero.
        $total = $total === null || $total < $ipv4 ? null : $total;

        return $total === null && $ipv4 === null
            ? null
            : new RouteCount($total, $ipv4, $total === null || $ipv4 === null ? null : $total - $ipv4);
    }

    private static function standardIsis(Client $client, Discoverer $discoverer, Device $device): ?Isis
    {
        $mib = $client->mibs()->isisMib();
        $systemId = self::systemId(new IsisMib($client->fetch([IsisMib::OBJECTS['isisSysID']]))->isisSysID());

        $circuits = $addresses = null;
        $adjacencies = [];
        foreach ($mib->isisISAdjTable()->valid('adjState') as $row) {
            $circuits ??= $mib->isisCircTable();
            if ($addresses === null) {
                $addresses = [];
                foreach ($mib->isisISAdjIPAddrTable()->valid('address') as $address) {
                    $addresses["$address->isisCircIndex.$address->isisISAdjIndex"][] = Address::ip($address->address);
                }
            }
            $ifIndex = $circuits->row($row->isisCircIndex)->circIfIndex;
            $adjacencies[] = new IsisAdjacency(
                self::systemId($row->adjNeighSysID) ?? '',
                null,
                self::ISIS[$row->adjState->name ?? ''] ?? null,
                self::LEVELS[$row->adjUsage->name ?? ''] ?? [],
                $ifIndex === null ? null : $device->linked($ifIndex),
                array_values(array_filter($addresses["$row->isisCircIndex.$row->adjIndex"] ?? [])),
                $discoverer->time($row->adjLastUpTime),
            );
        }

        return $systemId === null && $adjacencies === [] ? null : new Isis($systemId, new IsisAdjacencyCollection($adjacencies));
    }

    /** This is an earlier draft of the standard */
    private static function ciscoIsis(Client $client, Discoverer $discoverer, Device $device): ?Isis
    {
        $mib = $client->mibs()->ciscoIetfIsisMib();
        $systemId = self::systemId(new CiscoIetfIsisMib($client->fetch([CiscoIetfIsisMib::OBJECTS['ciiSysID']]))->ciiSysID());

        $circuits = $addresses = null;
        $adjacencies = [];
        foreach ($mib->ciiISAdjTable()->valid('adjState') as $row) {
            $circuits ??= $mib->ciiCircTable();
            if ($addresses === null) {
                $addresses = [];
                foreach ($mib->ciiISAdjIPAddrTable()->valid('address') as $address) {
                    $addresses["$address->ciiCircIndex.$address->ciiISAdjIndex"][] = Address::ip($address->address);
                }
            }
            $ifIndex = $circuits->row($row->ciiCircIndex)->circIfIndex;
            $adjacencies[] = new IsisAdjacency(
                self::systemId($row->adjNeighSysID) ?? '',
                null,
                self::ISIS[$row->adjState->name ?? ''] ?? null,
                self::LEVELS[$row->adjUsage->name ?? ''] ?? [],
                $ifIndex === null ? null : $device->linked($ifIndex),
                array_values(array_filter($addresses["$row->ciiCircIndex.$row->adjIndex"] ?? [])),
                $discoverer->time($row->adjLastUpTime),
            );
        }

        return $systemId === null && $adjacencies === [] ? null : new Isis($systemId, new IsisAdjacencyCollection($adjacencies));
    }

    /**
     * @return list<BfdSession>
     */
    private static function standardBfd(Client $client, Discoverer $discoverer, Device $device): array
    {
        $sessions = [];
        foreach ($client->mibs()->bfdStdMib()->bfdSessTable()->valid('state') as $row) {
            $sessions[] = new BfdSession(
                Address::ip($row->dstAddr),
                Address::ip($row->srcAddr),
                self::BFD[$row->state->name ?? ''] ?? null,
                $row->interface > 0 ? $device->linked($row->interface) : null,
                $row->state?->name === 'up' ? $discoverer->time($row->upTime) : null,
                self::DIAGNOSTICS[$row->raw('diag') ?? -1] ?? null,
            );
        }

        return $sessions;
    }

    /**
     * This is an earlier draft of the standard, which does not have our own address
     *
     * @return list<BfdSession>
     */
    private static function ciscoBfd(Client $client, Discoverer $discoverer, Device $device): array
    {
        $sessions = [];
        foreach ($client->mibs()->ciscoIetfBfdMib()->ciscoBfdSessTable()->valid('state') as $row) {
            $sessions[] = new BfdSession(
                Address::ip($row->addr),
                null,
                self::BFD[$row->state->name ?? ''] ?? null,
                $row->interface > 0 ? $device->linked($row->interface) : null,
                $row->state?->name === 'up' ? $discoverer->time($row->upTime) : null,
                self::DIAGNOSTICS[$row->raw('diag') ?? -1] ?? null,
            );
        }

        return $sessions;
    }

    /**
     * This is another early draft, and their own table has the interface. The MIB can be read as either end's address, and so we check
     * if it is one of ours.
     *
     * @return list<BfdSession>
     */
    private static function juniperBfd(Client $client, Discoverer $discoverer, Device $device): array
    {
        $interfaces = $client->mibs()->juniperBfdMib()->jnxBfdSessTable();

        $sessions = [];
        $ours = null;
        foreach ($client->mibs()->juniperBfdExperimentMib()->bfdSessTable()->valid('state') as $index => $row) {
            $ours ??= array_map(fn (IpAddress $ip) => $ip->address, array_merge(...array_values($discoverer->ipAddresses())));
            $address = Address::ip($row->addr);
            $isOurs = in_array($address, $ours, true);
            $ifIndex = $discoverer->names()[$interfaces->row($index)->intfName ?? ''] ?? null;

            $sessions[] = new BfdSession(
                $isOurs ? null : $address,
                $isOurs ? $address : null,
                self::BFD[$row->state->name ?? ''] ?? null,
                $ifIndex === null ? null : $device->linked($ifIndex),
                $row->state?->name === 'up' ? $discoverer->time($row->upTime) : null,
                // theirs start from one rather than zero
                self::DIAGNOSTICS[($row->raw('perfLastCommLostDiag') ?? 0) - 1] ?? null,
            );
        }

        return $sessions;
    }

    /**
     * @return list<BfdSession>
     */
    private static function huaweiBfd(Client $client, Device $device): array
    {
        $sessions = [];
        foreach ($client->mibs()->huaweiBfdMib()->hwBfdSessionTable()->valid('state') as $row) {
            $peer = $row->isIPv6Addr === true ? null : self::id($row->peerAddr);
            $source = $row->isIPv6Addr === true ? null : self::id($row->sourceAddr);
            $sessions[] = new BfdSession(
                $peer ?? Address::ip($row->peerInetAddr) ?? Address::ip($row->peerIpv6Addr),
                $source ?? Address::ip($row->sourceIpv6Addr),
                self::BFD[$row->state ?? -1] ?? null,
                $row->bindIfIndex > 0 ? $device->linked($row->bindIfIndex) : null,
                null,
                self::DIAGNOSTICS[$row->diag ?? -1] ?? null,
                Hardware::text($row->vpnName),
            );
        }

        return $sessions;
    }

    /**
     * Their interfaces have numbers of their own, which are not an ifIndex
     *
     * @return list<BfdSession>
     */
    private static function nokiaBfd(Client $client, Discoverer $discoverer): array
    {
        $sessions = [];
        foreach ($client->mibs()->timetraVrtrMib()->vRtrIfBfdSessionTable()->valid('state') as $row) {
            $sessions[] = new BfdSession(
                Address::ip($row->remAddr),
                Address::ip($row->lclAddr),
                self::BFD[$row->state->name ?? ''] ?? null,
                null,
                $row->state?->name === 'up' ? $discoverer->time($row->lastUpTime) : null,
                null,
                $row->vRtrID === 1 ? null : (string) $row->vRtrID,
            );
        }

        return $sessions;
    }

    /**
     * Which of our interfaces has a subnet with this in
     */
    private static function interfaceWith(Discoverer $discoverer, string $address): ?int
    {
        $found = null;
        $longest = -1;
        $ip = ip2long($address);
        foreach ($discoverer->ipAddresses() as $ifIndex => $addresses) {
            foreach ($addresses as $ours) {
                $length = $ours->prefixLength;
                if (!$ours->isIpv6() && $length > $longest && ($ip ^ (int) ip2long($ours->address)) >> (32 - $length) === 0) {
                    $found = $ifIndex;
                    $longest = $length;
                }
            }
        }

        return $found;
    }

    private static function area(Client $client, Discoverer $discoverer, int $ifIndex): ?string
    {
        $table = $discoverer->ospfInterfaces();
        foreach ([...array_map(fn ($ip) => "$ip->address.0", $discoverer->ipAddresses()[$ifIndex] ?? []), "0.0.0.0.$ifIndex"] as $index) {
            $area = str_contains($index, ':') ? null : $table->row($index)->ifAreaId;
            if ($area !== null) {
                return $area;
            }
        }

        return null;
    }

    /**
     * @return array<string, string> By ifIndex and instance
     */
    private static function areas(Ospfv3Mib $mib): array
    {
        $areas = [];
        foreach ($mib->ospfv3IfTable()->valid() as $row) {
            if ($row->areaId !== null) {
                $areas["$row->index.$row->instId"] = (string) long2ip($row->areaId);
            }
        }

        return $areas;
    }

    /** All zeros if there is none */
    private static function id(?string $id): ?string
    {
        return in_array($id, ['', '0.0.0.0'], true) ? null : $id;
    }

    /**
     * @param string|null $bytes Six of them. All zeros if there is none.
     */
    private static function systemId(?string $bytes): ?string
    {
        return $bytes === null || trim($bytes, "\0") === '' ? null : implode('.', str_split(bin2hex($bytes), 4));
    }
}
