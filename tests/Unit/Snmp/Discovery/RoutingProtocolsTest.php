<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Snmp\Discovery;

use Parley\Network\BfdState;
use Parley\Network\IsisState;
use Parley\Network\OspfState;
use Parley\Network\Problem;
use Parley\Network\RouteCount;
use Parley\Network\VirtualRouterState;
use Parley\Snmp\Mib\BfdStdMib\BfdSessEntry;
use Parley\Snmp\Mib\CiscoHsrpMib\CHsrpGrpEntry;
use Parley\Snmp\Mib\CiscoIetfBfdMib\CiscoBfdSessEntry;
use Parley\Snmp\Mib\CiscoIetfIsisMib;
use Parley\Snmp\Mib\CiscoIetfIsisMib\CiiCircEntry;
use Parley\Snmp\Mib\CiscoIetfIsisMib\CiiISAdjEntry;
use Parley\Snmp\Mib\HuaweiBfdMib\HwBfdSessionEntry;
use Parley\Snmp\Mib\IfMib\IfEntry;
use Parley\Snmp\Mib\IpForwardMib;
use Parley\Snmp\Mib\IpMib\IpAddrEntry;
use Parley\Snmp\Mib\IsisMib;
use Parley\Snmp\Mib\IsisMib\IsisCircEntry;
use Parley\Snmp\Mib\IsisMib\IsisISAdjEntry;
use Parley\Snmp\Mib\IsisMib\IsisISAdjIPAddrEntry;
use Parley\Snmp\Mib\JuniperBfdExperimentMib\BfdSessEntry as JuniperBfdSessEntry;
use Parley\Snmp\Mib\JuniperBfdMib\JnxBfdSessEntry;
use Parley\Snmp\Mib\OspfMib;
use Parley\Snmp\Mib\OspfMib\OspfIfEntry;
use Parley\Snmp\Mib\OspfMib\OspfNbrEntry;
use Parley\Snmp\Mib\Ospfv3Mib\Ospfv3IfEntry;
use Parley\Snmp\Mib\Ospfv3Mib\Ospfv3NbrEntry;
use Parley\Snmp\Mib\Snmpv2Mib;
use Parley\Snmp\Mib\TimetraVrtrMib\VRtrIfBfdSessionEntry;
use Parley\Snmp\Mib\VrrpMib\VrrpAssoIpAddrEntry;
use Parley\Snmp\Mib\VrrpMib\VrrpOperEntry;
use Parley\Snmp\Mib\Vrrpv3Mib\Vrrpv3AssociatedIpAddrEntry;
use Parley\Snmp\Mib\Vrrpv3Mib\Vrrpv3OperationsEntry;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * OSPF, IS-IS, BFD and VRRP, and how many routes there are
 */
final class RoutingProtocolsTest extends TestCase
{
    private const array PORTS = [1 => 'et1', 2 => 'et2', 3 => 'et3'];

    public function testOspf(): void
    {
        $device = Values::open(Values::device(
            Values::JUNIPER,
            self::PORTS,
            Values::objects(OspfMib::OBJECTS, ['ospfRouterId' => self::ip('198.51.100.1'), 'ospfAdminStat' => 1]),
            Values::table(IpAddrEntry::class, [
                '192.0.2.1' => ['ifIndex' => 1, 'netMask' => self::ip('255.255.255.0')],
                '192.0.2.129' => ['ifIndex' => 2, 'netMask' => self::ip('255.255.255.252')],
            ]),
            Values::table(OspfIfEntry::class, [
                '192.0.2.1.0' => ['ifAreaId' => self::ip('0.0.0.0')],
                '192.0.2.129.0' => ['ifAreaId' => self::ip('0.0.0.7')],
            ]),
            Values::table(OspfNbrEntry::class, [
                '192.0.2.2.0' => ['nbrRtrId' => self::ip('198.51.100.2'), 'nbrPriority' => 1, 'nbrState' => 8, 'nbrEvents' => 6],
                '192.0.2.3.0' => ['nbrRtrId' => self::ip('198.51.100.3'), 'nbrState' => 4],
                // the more specific of the two
                '192.0.2.130.0' => ['nbrRtrId' => self::ip('198.51.100.4'), 'nbrState' => 5],
                // unnumbered
                '0.0.0.0.3' => ['nbrRtrId' => self::ip('198.51.100.5'), 'nbrState' => 1],
            ]),
            Values::table(Ospfv3IfEntry::class, ['3.0' => ['areaId' => 7]]),
            Values::table(Ospfv3NbrEntry::class, ['3.0.3325256710' => [
                'addressType' => 2, 'address' => (string) inet_pton('fe80::1'), 'state' => 8,
            ]]),
        ));

        self::assertSame('198.51.100.1', $device->ospf?->routerId);
        $neighbours = $device->ospf->neighbours;
        self::assertSame([
            ['198.51.100.2', '192.0.2.2', 2, OspfState::Full, 'et1', '0.0.0.0'],
            ['198.51.100.3', '192.0.2.3', 2, OspfState::TwoWay, 'et1', '0.0.0.0'],
            ['198.51.100.4', '192.0.2.130', 2, OspfState::ExchangeStart, 'et2', '0.0.0.7'],
            ['198.51.100.5', null, 2, OspfState::Down, 'et3', null],
            ['198.51.100.6', 'fe80::1', 3, OspfState::Full, 'et3', '0.0.0.7'],
        ], $neighbours->map(fn ($n) => [$n->routerId, $n->address, $n->version, $n->state, $n->interface?->name, $n->area]));
        self::assertSame([1, 6], [$neighbours[0]?->priority, $neighbours[0]?->stateChanges]);
        self::assertCount(3, $neighbours->up());
        self::assertSame(['198.51.100.4', '198.51.100.5'], $neighbours->down()->pluck('routerId'));
        self::assertCount(2, $neighbours->onInterface($device->interface('et3')));
        self::assertSame(['OSPF neighbour 198.51.100.4: exchange-start', 'OSPF neighbour 198.51.100.5: down'], self::problems($device));
        self::assertSame($device->interface('et2'), $device->problems()[0]?->interface);
    }

    /**
     * Some always have an ID
     */
    #[TestWith([1, '198.51.100.1', true])]
    #[TestWith([2, '198.51.100.1', false])]
    #[TestWith([1, '0.0.0.0', false])]
    public function testOspfWithoutAnyNeighbours(int $status, string $routerId, bool $isUsed): void
    {
        $device = Values::open(Values::device(Values::OTHER, [], Values::objects(OspfMib::OBJECTS, ['ospfRouterId' => self::ip($routerId), 'ospfAdminStat' => $status])));

        self::assertSame($isUsed, $device->ospf !== null);
    }

    public function testIsis(): void
    {
        $device = Values::open(Values::device(
            Values::JUNIPER,
            self::PORTS,
            Values::objects(Snmpv2Mib::OBJECTS, ['sysUpTime' => new Value(ValueType::TimeTicks, 100_000)]),
            Values::objects(IsisMib::OBJECTS, ['isisSysID' => "\x19\x21\x68\x00\x10\x01"]),
            Values::table(IsisCircEntry::class, [559 => ['circIfIndex' => 1], 560 => ['circIfIndex' => 2]]),
            Values::table(IsisISAdjEntry::class, [
                '559.1' => ['adjState' => 3, 'adjNeighSysID' => "\x19\x21\x68\x00\x10\x02", 'adjUsage' => 3, 'adjLastUpTime' => new Value(ValueType::TimeTicks, 40_000)],
                '560.1' => ['adjState' => 2, 'adjNeighSysID' => "\x19\x21\x68\x00\x10\x03", 'adjUsage' => 2, 'adjLastUpTime' => new Value(ValueType::TimeTicks, 0)],
            ]),
            Values::table(IsisISAdjIPAddrEntry::class, ['559.1.1' => ['type' => 1, 'address' => "\xC0\0\x02\x02"]]),
        ));

        self::assertSame('1921.6800.1001', $device->isis?->systemId);
        $adjacencies = $device->isis->adjacencies;
        self::assertSame([
            ['1921.6800.1002', IsisState::Up, [1, 2], 'et1', ['192.0.2.2']],
            ['1921.6800.1003', IsisState::Initialising, [2], 'et2', []],
        ], $adjacencies->map(fn ($a) => [$a->systemId, $a->state, $a->levels, $a->interface?->name, $a->addresses]));
        self::assertEqualsWithDelta(time() - 600, $adjacencies[0]?->upSince?->getTimestamp(), 2);
        self::assertNull($adjacencies[1]?->upSince);
        self::assertCount(1, $adjacencies->up());
        self::assertSame(['IS-IS adjacency with 1921.6800.1003: initialising'], self::problems($device));
    }

    public function testCiscoHasItsOwnIsis(): void
    {
        $device = Values::open(Values::device(
            Values::CISCO,
            self::PORTS,
            Values::objects(CiscoIetfIsisMib::OBJECTS, ['ciiSysID' => "\x19\x21\x68\x00\x10\x01"]),
            Values::table(CiiCircEntry::class, [32 => ['circIfIndex' => 2]]),
            Values::table(CiiISAdjEntry::class, ['32.1' => ['adjState' => 1, 'adjNeighSysID' => "\x19\x21\x68\x00\x10\x02", 'adjUsage' => 1]]),
        ));

        self::assertSame('1921.6800.1001', $device->isis?->systemId);
        self::assertSame(['et2'], $device->isis->adjacencies->down()->map(fn ($a) => $a->interface?->name));
    }

    public function testBfd(): void
    {
        $device = Values::open(Values::device(
            Values::ARISTA,
            self::PORTS,
            Values::objects(Snmpv2Mib::OBJECTS, ['sysUpTime' => new Value(ValueType::TimeTicks, 100_000)]),
            Values::table(BfdSessEntry::class, [
                1 => ['state' => 4, 'interface' => 1, 'dstAddr' => "\xC0\0\x02\x02", 'srcAddr' => "\xC0\0\x02\x01", 'diag' => 0, 'upTime' => new Value(ValueType::TimeTicks, 40_000)],
                2 => ['state' => 2, 'interface' => 0, 'dstAddr' => (string) inet_pton('2001:db8::2'), 'diag' => 1],
                3 => ['state' => 1, 'dstAddr' => "\xC0\0\x02\x03"],
            ]),
        ));

        self::assertSame([
            ['192.0.2.2', '192.0.2.1', BfdState::Up, 'et1', null],
            ['2001:db8::2', null, BfdState::Down, null, 'Control Detection Time Expired'],
            ['192.0.2.3', null, BfdState::AdminDown, null, null],
        ], $device->bfdSessions->map(fn ($s) => [$s->address, $s->localAddress, $s->state, $s->interface?->name, $s->reason]));
        self::assertEqualsWithDelta(time() - 600, $device->bfdSessions[0]?->upSince?->getTimestamp(), 2);
        self::assertCount(1, $device->bfdSessions->up());
        self::assertSame(['BFD session with 2001:db8::2: down'], self::problems($device), 'Not that which is shut down');
    }

    public function testVendorsWithTheirOwnBfd(): void
    {
        $cisco = Values::open(Values::device(
            Values::CISCO,
            self::PORTS,
            Values::objects(Snmpv2Mib::OBJECTS, ['sysUpTime' => new Value(ValueType::TimeTicks, 100_000)]),
            Values::table(CiscoBfdSessEntry::class, [
                1 => ['state' => 4, 'addrType' => 1, 'addr' => "\xC0\0\x02\x02", 'interface' => 1, 'diag' => 0, 'upTime' => new Value(ValueType::TimeTicks, 40_000)],
                2 => ['state' => 2, 'addrType' => 2, 'addr' => (string) inet_pton('2001:db8::2'), 'interface' => 2, 'diag' => 3],
            ]),
        ));
        self::assertSame([
            ['192.0.2.2', BfdState::Up, 'et1', null, true],
            ['2001:db8::2', BfdState::Down, 'et2', 'Neighbour Signalled Session Down', false],
        ], $cisco->bfdSessions->map(fn ($s) => [$s->address, $s->state, $s->interface?->name, $s->reason, $s->upSince !== null]));

        $juniper = Values::open(Values::device(
            Values::JUNIPER,
            self::PORTS,
            Values::objects(Snmpv2Mib::OBJECTS, ['sysUpTime' => new Value(ValueType::TimeTicks, 100_000)]),
            Values::table(IpAddrEntry::class, ['192.0.2.1' => ['ifIndex' => 1, 'netMask' => self::ip('255.255.255.0')]]),
            Values::table(JuniperBfdSessEntry::class, [
                1 => ['state' => 4, 'addrType' => 1, 'addr' => "\xC0\0\x02\x02", 'upTime' => new Value(ValueType::TimeTicks, 40_000), 'perfLastCommLostDiag' => 1],
                2 => ['state' => 2, 'addrType' => 1, 'addr' => "\xC0\0\x02\x01", 'perfLastCommLostDiag' => 2],
            ]),
            Values::table(JnxBfdSessEntry::class, [1 => ['intfName' => 'et1'], 2 => ['intfName' => '']]),
        ));
        self::assertSame([
            ['192.0.2.2', null, BfdState::Up, 'et1', null, true],
            [null, '192.0.2.1', BfdState::Down, null, 'Control Detection Time Expired', false],
        ], $juniper->bfdSessions->map(fn ($s) => [$s->address, $s->localAddress, $s->state, $s->interface?->name, $s->reason, $s->upSince !== null]));

        $huawei = Values::open(Values::device(Values::HUAWEI, self::PORTS, Values::table(HwBfdSessionEntry::class, [
            1 => ['peerAddr' => self::ip('192.0.2.2'), 'sourceAddr' => self::ip('192.0.2.1'), 'state' => 3, 'diag' => 0, 'bindIfIndex' => 2, 'isIPv6Addr' => 2],
            2 => ['peerAddr' => self::ip('0.0.0.0'), 'state' => 0, 'diag' => 7, 'bindIfIndex' => 0, 'isIPv6Addr' => 1, 'peerIpv6Addr' => (string) inet_pton('2001:db8::2')],
        ])));
        self::assertSame([
            ['192.0.2.2', '192.0.2.1', BfdState::Up, 'et2', null],
            ['2001:db8::2', null, BfdState::AdminDown, null, 'Administratively Down'],
        ], $huawei->bfdSessions->map(fn ($s) => [$s->address, $s->localAddress, $s->state, $s->interface?->name, $s->reason]));

        $nokia = Values::open(Values::device(Values::NOKIA, [], Values::table(VRtrIfBfdSessionEntry::class, [
            '1.2.1.4.192.0.2.1.1.4.192.0.2.2' => ['state' => 3],
            '5.2.1.4.192.0.2.1.1.4.192.0.2.3' => ['state' => 1],
        ])));
        self::assertSame([
            ['192.0.2.2', '192.0.2.1', BfdState::Up, null],
            ['192.0.2.3', '192.0.2.1', BfdState::Down, '5'],
        ], $nokia->bfdSessions->map(fn ($s) => [$s->address, $s->localAddress, $s->state, $s->instance]));
    }

    public function testVrrp(): void
    {
        $old = Values::table(VrrpOperEntry::class, [
            '1.10' => ['state' => 3, 'priority' => 200, 'masterIpAddr' => self::ip('192.0.2.2')],
            '2.20' => ['state' => 1, 'priority' => 100, 'masterIpAddr' => self::ip('0.0.0.0')],
            '3.30' => ['state' => 1, 'priority' => 100],
        ]) + Values::table(VrrpAssoIpAddrEntry::class, ['1.10.192.0.2.1' => ['addrRowStatus' => 1], '2.20.198.51.100.1' => ['addrRowStatus' => 1]])
            + Values::table(IfEntry::class, [1 => ['adminStatus' => 1], 2 => ['adminStatus' => 1], 3 => ['adminStatus' => 2]]);
        $device = Values::open(Values::device(Values::JUNIPER, self::PORTS, $old));

        self::assertSame([
            [10, 'VRRP', VirtualRouterState::Active, ['192.0.2.1'], 'et1', 200, '192.0.2.2'],
            [20, 'VRRP', VirtualRouterState::Down, ['198.51.100.1'], 'et2', 100, null],
            [30, 'VRRP', VirtualRouterState::Down, [], 'et3', 100, null],
        ], self::routers($device));
        self::assertSame([10], $device->virtualRouters->active()->pluck('id'));
        self::assertSame(['VRRP group 20 on et2: not running'], self::problems($device), 'Not that on a port which is shut down');

        $new = Values::table(Vrrpv3OperationsEntry::class, [
            '1.10.1' => ['operationsMasterIpAddr' => "\xC0\0\x02\x02", 'operationsStatus' => 2, 'operationsPriority' => 100],
            '1.10.2' => ['operationsMasterIpAddr' => (string) inet_pton('fe80::1'), 'operationsStatus' => 3, 'operationsPriority' => 110],
        ]) + Values::table(Vrrpv3AssociatedIpAddrEntry::class, [
            '1.10.1.4.192.0.2.1' => ['rowStatus' => 1],
            '1.10.2.16.32.1.13.184.0.0.0.0.0.0.0.0.0.0.0.1' => ['rowStatus' => 1],
        ]);
        $device = Values::open(Values::device(Values::JUNIPER, self::PORTS, $new, $old));
        self::assertSame([
            [10, 'VRRP', VirtualRouterState::Backup, ['192.0.2.1'], 'et1', 100, '192.0.2.2'],
            [10, 'VRRP', VirtualRouterState::Active, ['2001:db8::1'], 'et1', 110, 'fe80::1'],
        ], self::routers($device), 'Not also those in the older MIB');
        self::assertCount(1, $device->virtualRouters->backup());
        self::assertCount(2, $device->virtualRouters->onInterface($device->interface('et1')));
    }

    public function testHsrp(): void
    {
        $device = Values::open(Values::device(Values::CISCO, self::PORTS, Values::table(CHsrpGrpEntry::class, [
            '1.0' => ['standbyState' => 5, 'priority' => 100, 'virtualIpAddr' => self::ip('192.0.2.1'), 'activeRouter' => self::ip('192.0.2.3')],
            '2.1' => ['standbyState' => 6, 'priority' => 110, 'virtualIpAddr' => self::ip('198.51.100.1'), 'activeRouter' => self::ip('198.51.100.2')],
        ])));

        self::assertSame([
            [0, 'HSRP', VirtualRouterState::Backup, ['192.0.2.1'], 'et1', 100, '192.0.2.3'],
            [1, 'HSRP', VirtualRouterState::Active, ['198.51.100.1'], 'et2', 110, '198.51.100.2'],
        ], self::routers($device));
    }

    #[TestWith([93, 92, new RouteCount(93, 92, 1)])]
    #[TestWith([null, 92, new RouteCount(null, 92)])]
    #[TestWith([0, 92, new RouteCount(null, 92)])]
    #[TestWith([93, null, new RouteCount(93)])]
    #[TestWith([null, null, null])]
    public function testRouteCount(?int $both, ?int $ipv4, ?RouteCount $expected): void
    {
        $objects = array_filter(['inetCidrRouteNumber' => $both, 'ipCidrRouteNumber' => $ipv4], fn (?int $n) => $n !== null);
        $device = Values::open(Values::device(Values::OTHER, [], Values::objects(IpForwardMib::OBJECTS, $objects)));

        self::assertEquals($expected, $device->routeCount);
    }

    public function testADeviceWithNoneOfThese(): void
    {
        $device = Values::open(Values::device(Values::OTHER, self::PORTS));

        self::assertSame([null, null, null, null, null], [$device->ospf, $device->isis, $device->routeCount, $device->stack, $device->mlag]);
        self::assertSame([0, 0, 0], [count($device->bfdSessions), count($device->virtualRouters), count($device->inventory)]);
    }

    /** @return list<array<mixed>> */
    private static function routers(\Parley\Network\Device $device): array
    {
        return $device->virtualRouters->map(fn ($r) => [$r->id, $r->protocol, $r->state, $r->addresses, $r->interface?->name, $r->priority, $r->activeAddress]);
    }

    /** @return list<string> */
    private static function problems(\Parley\Network\Device $device): array
    {
        return array_map(fn (Problem $problem) => (string) $problem, $device->problems()->all());
    }

    private static function ip(string $address): Value
    {
        return new Value(ValueType::IpAddress, $address);
    }
}
