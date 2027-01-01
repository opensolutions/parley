<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Eapi;

use Parley\Eapi\Client;
use Parley\Exception\AuthenticationException;
use Parley\Network\BfdState;
use Parley\Network\Device;
use Parley\Network\IsisState;
use Parley\Network\OspfState;
use Parley\Network\RouteCount;
use Parley\Network\VirtualRouterState;
use PHPUnit\Framework\TestCase;

/**
 * BFD is as a 7280 has it. The others are how Arista says that they are, as we have no device with any of them.
 */
final class RoutingProtocolsTest extends TestCase
{
    public function testOspf(): void
    {
        $entry = fn (string $id, string $state, string $interface, string $address) => [
            'routerId' => $id, 'priority' => 1, 'interfaceName' => $interface, 'adjacencyState' => $state, 'interfaceAddress' => $address,
            'details' => ['areaId' => '0.0.0.0', 'numberOfStateChanges' => 6],
        ];
        $device = self::open([
            'show ip ospf' => ['vrfs' => ['default' => ['instList' => ['1' => ['routerId' => '198.51.100.1']]]]],
            'show ip ospf neighbor' => ['vrfs' => [
                'default' => ['instList' => ['1' => ['ospfNeighborEntries' => [$entry('198.51.100.2', 'full', 'Ethernet1', '192.0.2.2')]]]],
                'customers' => ['instList' => ['2' => ['ospfNeighborEntries' => [$entry('198.51.100.3', 'exchStart', 'Ethernet2', '192.0.2.6')]]]],
            ]],
            'show ospfv3 neighbor' => ['vrfs' => ['default' => ['addressFamily' => ['ipv6' => ['ospfNeighborEntries' => [$entry('198.51.100.2', '2Ways', 'Ethernet1', 'fe80::2')]]]]]],
        ]);

        self::assertSame('198.51.100.1', $device->ospf?->routerId);
        self::assertSame([
            ['198.51.100.2', '192.0.2.2', 2, OspfState::Full, 'Ethernet1', '0.0.0.0', 6, null],
            ['198.51.100.3', '192.0.2.6', 2, OspfState::ExchangeStart, 'Ethernet2', '0.0.0.0', 6, 'customers'],
            ['198.51.100.2', 'fe80::2', 3, OspfState::TwoWay, 'Ethernet1', '0.0.0.0', 6, null],
        ], $device->ospf->neighbours->map(fn ($n) => [$n->routerId, $n->address, $n->version, $n->state, $n->interface?->name, $n->area, $n->stateChanges, $n->instance]));
        self::assertSame(['OSPF neighbour 198.51.100.3: exchange-start'], self::problems($device));
    }

    public function testIsis(): void
    {
        $device = self::open([
            'show isis summary' => ['vrfs' => ['default' => ['isisInstances' => ['CORE' => ['systemId' => '1921.6800.1001']]]]],
            'show isis neighbors' => ['vrfs' => ['default' => ['isisInstances' => ['CORE' => ['neighbors' => [
                '1921.6800.1002' => ['adjacencies' => [[
                    'hostname' => 'core2', 'level' => 'level-1-2', 'interfaceName' => 'Ethernet1', 'state' => 'up',
                    'details' => ['stateChanged' => 1_800_000_000, 'ip4Address' => '192.0.2.2', 'ip6Address' => '::'],
                ]]],
                '1921.6800.1003' => ['adjacencies' => [['hostname' => 'core3', 'level' => 'level-2', 'interfaceName' => 'Ethernet2', 'state' => 'init']]],
            ]]]]]],
        ]);

        self::assertSame('1921.6800.1001', $device->isis?->systemId);
        self::assertSame([
            ['1921.6800.1002', 'core2', IsisState::Up, [1, 2], 'Ethernet1', ['192.0.2.2'], 1_800_000_000],
            ['1921.6800.1003', 'core3', IsisState::Initialising, [2], 'Ethernet2', [], null],
        ], $device->isis->adjacencies->map(fn ($a) => [$a->systemId, $a->name, $a->state, $a->levels, $a->interface?->name, $a->addresses, $a->upSince?->getTimestamp()]));
        self::assertSame(['IS-IS adjacency with core3: initialising'], self::problems($device));
    }

    public function testBfd(): void
    {
        $device = self::open(['show bfd peers' => ['vrfs' => [
            'default' => [
                // as EOS 4.35 has it
                'ipv4Neighbors' => ['192.0.2.2' => ['peers' => ['Ethernet1' => ['types' => ['normal' => ['peerStats' => ['192.0.2.1' => [
                    'status' => 'up', 'lastUp' => 1_800_000_000.5, 'lastDown' => 0, 'lastDiag' => 'diagNone', 'l3intf' => 'Ethernet1',
                ]]]]]]]],
                'ipv6Neighbors' => ['2001:db8::2' => ['peerStats' => ['' => ['status' => 'down', 'lastUp' => 1_800_000_000, 'lastDiag' => 'diagCtrlTimeout', 'l3intf' => '']]]],
            ],
            'customers' => ['ipv4Neighbors' => ['192.0.2.6' => ['peerStats' => ['Ethernet2' => ['status' => 'adminDown']]]]],
        ]]]);

        self::assertSame([
            ['192.0.2.2', '192.0.2.1', BfdState::Up, 'Ethernet1', 1_800_000_000, null, null],
            ['2001:db8::2', null, BfdState::Down, null, null, 'Control Detection Time Expired', null],
            ['192.0.2.6', null, BfdState::AdminDown, 'Ethernet2', null, null, 'customers'],
        ], $device->bfdSessions->map(fn ($s) => [$s->address, $s->localAddress, $s->state, $s->interface?->name, $s->upSince?->getTimestamp(), $s->reason, $s->instance]));
        self::assertSame(['BFD session with 2001:db8::2: down'], self::problems($device));
    }

    public function testVrrp(): void
    {
        $device = self::open(['show vrrp' => ['virtualRouters' => [
            ['groupId' => 10, 'interface' => 'Ethernet1', 'state' => 'master', 'virtualIp' => '192.0.2.1', 'priority' => 200, 'masterAddr' => '192.0.2.2', 'vrfName' => 'default'],
            ['groupId' => 20, 'interface' => 'Ethernet2', 'state' => 'backup', 'virtualIp' => '0.0.0.0', 'virtualIpv6' => '2001:db8::1', 'priority' => 100, 'vrfName' => 'customers'],
        ]]]);

        self::assertSame([
            [10, VirtualRouterState::Active, ['192.0.2.1'], 'Ethernet1', 200, '192.0.2.2', null],
            [20, VirtualRouterState::Backup, ['2001:db8::1'], 'Ethernet2', 100, null, 'customers'],
        ], $device->virtualRouters->map(fn ($r) => [$r->id, $r->state, $r->addresses, $r->interface?->name, $r->priority, $r->activeAddress, $r->instance]));
    }

    public function testMlag(): void
    {
        $mlag = [
            'state' => 'active', 'negStatus' => 'connected', 'domainId' => 'pair1', 'peerAddress' => '192.0.2.2', 'peerLink' => 'Port-Channel1',
            'peerLinkStatus' => 'up', 'configSanity' => 'consistent',
        ];
        $device = self::open([
            'show mlag' => $mlag,
            'show mlag interfaces' => ['interfaces' => [
                '20' => ['localInterface' => 'Port-Channel20', 'status' => 'active-partial', 'localInterfaceStatus' => 'up', 'peerInterfaceStatus' => 'down'],
                '10' => ['localInterface' => 'Port-Channel10', 'status' => 'active-full', 'localInterfaceStatus' => 'up', 'peerInterfaceStatus' => 'up'],
            ]],
        ]);

        self::assertSame(
            ['pair1', true, '192.0.2.2', 'Port-Channel1', true, true],
            [$device->mlag?->domain, $device->mlag?->isPeerUp, $device->mlag?->peerAddress, $device->mlag?->peerLink?->name, $device->mlag?->isPeerLinkUp, $device->mlag?->isConsistent],
        );
        self::assertSame([10 => 'Port-Channel10', 20 => 'Port-Channel20'], array_map(fn ($if) => $if->interface?->name, $device->mlag->interfaces ?? []));
        self::assertSame(['Port-Channel20: down on the other switch'], self::problems($device));

        $broken = self::open(['show mlag' => ['negStatus' => 'connecting', 'peerLinkStatus' => 'down', 'configSanity' => 'inconsistent'] + $mlag]);
        self::assertSame([
            'MLAG: cannot reach the other switch',
            'MLAG: the link to the other switch is down',
            'MLAG: the config of the two switches does not agree',
        ], self::problems($broken));

        self::assertNull(self::open(['show mlag' => ['state' => 'disabled']])->mlag);
    }

    public function testRoutesAndDisks(): void
    {
        $device = self::open([
            'show ip route summary' => ['vrfs' => ['default' => ['totalRoutes' => 92]]],
            'show ipv6 route summary' => ['totalRoutes' => 3],
            'show file systems' => ['fileSystems' => [
                ['prefix' => 'flash:', 'size' => 1000, 'free' => 40],
                ['prefix' => 'http:', 'size' => 0, 'free' => 0],
            ]],
        ]);

        self::assertEquals(new RouteCount(95, 92, 3), $device->routeCount);
        self::assertSame([['flash', 960, 96.0]], array_map(fn ($disk) => [$disk->name, $disk->used, $disk->percentUsed], $device->health->disks));
        self::assertSame(['The disk flash is 96% full'], self::problems($device));
    }

    /**
     * A 7280 does not let a user with the fewest rights run these two
     */
    public function testAUserWithoutTheRightsForEverything(): void
    {
        $transport = new FakeTransport(
            ['show version' => ['memTotal' => 100, 'memFree' => 50], 'show interfaces' => ['interfaces' => []], 'show mlag' => ['state' => 'active', 'peerLinkStatus' => 'down']],
            ['show vrrp', 'show file systems'],
        );
        $device = new Client($transport)->device();

        self::assertSame([], $device->health->disks);
        self::assertCount(1, $device->health->memory);
        self::assertSame(['MLAG: the link to the other switch is down'], self::problems($device), 'The rest are still found');

        $this->expectException(AuthenticationException::class);
        $device->virtualRouters;
    }

    public function testNoneOfThese(): void
    {
        $device = self::open([]);

        self::assertSame([null, null, null, null, null], [$device->ospf, $device->isis, $device->mlag, $device->stack, $device->routeCount]);
        self::assertSame([0, 0, 0], [count($device->bfdSessions), count($device->virtualRouters), count($device->inventory)]);
    }

    /** @return list<string> */
    private static function problems(Device $device): array
    {
        return array_map(strval(...), $device->problems()->all());
    }

    /** @param array<string, array<string, mixed>> $output By command */
    private static function open(array $output): Device
    {
        $names = ['Ethernet1', 'Ethernet2', 'Port-Channel1', 'Port-Channel10', 'Port-Channel20'];

        return new Client(new FakeTransport($output + [
            'show interfaces' => ['interfaces' => array_fill_keys($names, ['interfaceStatus' => 'connected', 'lineProtocolStatus' => 'up'])],
            'show snmp mib ifmib ifindex' => ['ifIndex' => array_combine($names, [1, 2, 1000001, 1000010, 1000020])],
        ]))->device();
    }
}
