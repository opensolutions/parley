<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Eapi;

use OpenSolutions\Parley\Eapi\Client;
use OpenSolutions\Parley\Eapi\Discovery\Commands;
use OpenSolutions\Parley\Network\AdminStatus;
use OpenSolutions\Parley\Network\BgpState;
use OpenSolutions\Parley\Network\Capability;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\HardwareStatus;
use OpenSolutions\Parley\Network\InterfaceKind;
use OpenSolutions\Parley\Network\OperStatus;
use OpenSolutions\Parley\Network\StpProtocol;
use OpenSolutions\Parley\Network\StpRole;
use OpenSolutions\Parley\Network\StpState;
use PHPUnit\Framework\TestCase;

/**
 * What the recording of a real device does not have
 */
final class DiscoveryTest extends TestCase
{
    public function testInterfaces(): void
    {
        $device = self::open([], [
            'Ethernet1' => ['interfaceStatus' => 'disabled', 'lineProtocolStatus' => 'down', 'bandwidth' => 10_000_000_000, 'lastStatusChangeTimestamp' => 1_800_000_000.4],
            'Ethernet1.10' => ['hardware' => 'subinterface'],
            'Vlan10' => ['hardware' => 'vlan'],
            'Tunnel1' => ['hardware' => 'greTunnel'],
            'Port-Channel1' => ['hardware' => 'portChannel'],
        ]);

        self::assertSame(
            [InterfaceKind::Physical, InterfaceKind::Subinterface, InterfaceKind::Vlan, InterfaceKind::Tunnel, InterfaceKind::Lag],
            $device->interfaces->pluck('kind'),
        );
        $if = $device->interface('Ethernet1');
        self::assertSame([AdminStatus::Down, OperStatus::Down, 10000], [$if->adminStatus, $if->operStatus, $if->speed]);
        self::assertSame(1_800_000_000, $if->lastChange?->getTimestamp());
        self::assertSame($if, $device->interface('Ethernet1.10')->parent);
        self::assertNull($device->findInterface('Ethernet2'));
        self::assertSame([], $device->lags->first()?->members->all());
        self::assertNull($if->inOctets);
        self::assertNull($if->errorDetail);
    }

    public function testAnInterfaceWithoutAnIndexStillHasANumber(): void
    {
        $device = self::open(['show snmp mib ifmib ifindex' => ['ifIndex' => ['Ethernet1' => 1]]], ['Ethernet1' => [], 'Ethernet2' => [], 'Ethernet3' => []]);

        self::assertSame([-2 => 'Ethernet3', -1 => 'Ethernet2', 1 => 'Ethernet1'], $device->interfaces->map(fn ($if) => $if->name));
        self::assertSame('Ethernet3', $device->interface('Ethernet3')->name);
    }

    public function testCommandsAreOnlyRunWhenTheyAreNeededAndOnlyOnce(): void
    {
        $transport = new FakeTransport(['show interfaces' => ['interfaces' => ['Ethernet1' => []]]]);
        $device = new Client($transport)->device();
        self::assertSame([], $transport->commands);

        $device->interfaces->pluck('name');
        $device->interfaces->pluck('mtu');
        self::assertSame(['show snmp mib ifmib ifindex', 'show interfaces'], $transport->commands);

        $device->interfaces->pluck('lacp');
        $device->interfaces->pluck('lacp');
        self::assertSame(['show lacp counters', 'show lacp interface'], array_slice($transport->commands, 2), 'Even if they fail');
    }

    public function testEveryCommandThatWeUseIsRecorded(): void
    {
        $used = [];
        foreach (glob(__DIR__ . '/../../../src/Eapi/Discovery/*.php') ?: [] as $file) {
            $code = preg_replace('/const array ALL = \[.*?\];/s', '', (string) file_get_contents($file));
            preg_match_all("/'(show [^']+)'/", (string) $code, $matches);
            $used = [...$used, ...$matches[1]];
        }

        self::assertEqualsCanonicalizing(array_values(array_unique($used)), Commands::ALL);
    }

    public function testNothingWorks(): void
    {
        $device = self::open([], []);

        self::assertNull($device->name);
        self::assertCount(0, $device->interfaces);
        self::assertSame([[], [], []], [$device->vlans, $device->macTable, $device->arpTable]);
        self::assertNull($device->bgp);
        self::assertNull($device->spanningTree);
        self::assertNull($device->lastConfigChange);
        self::assertSame([], $device->health->fans);
        self::assertSame([], $device->problems());
    }

    public function testLacp(): void
    {
        $state = ['activity' => true, 'timeout' => false, 'aggregation' => true, 'synchronization' => true, 'collecting' => true, 'distributing' => true];
        $device = self::open([
            'show port-channel detailed' => ['portChannels' => ['Port-Channel1' => [
                'activePorts' => ['Ethernet1' => ['protocol' => 'lacp'], 'PeerEthernet1' => []],
                'inactivePorts' => ['Ethernet2' => ['reasonUnconfigured' => 'waiting for LACP response']],
            ]]],
            'show lacp interface' => ['portChannels' => ['Port-Channel1' => ['interfaces' => [
                'Ethernet1' => [
                    'actorPortState' => ['timeout' => true] + $state,
                    'partnerPortState' => $state,
                    'partnerSysId' => '8000,00-1c-73-aa-bb-cc',
                    'partnerOperKey' => '0x017b',
                    'partnerPortId' => 313,
                ],
                'Ethernet2' => [
                    'actorPortState' => ['activity' => true, 'defaulted' => true],
                    'partnerSysId' => '0000,00-00-00-00-00-00',
                    'partnerOperKey' => '0x0000',
                ],
            ]]]],
            'show lacp counters' => ['portChannels' => ['Port-Channel1' => ['interfaces' => ['Ethernet1' => ['lacpdusRxCount' => 5, 'lacpdusTxCount' => 6]]]]],
        ], ['Ethernet1' => self::UP, 'Ethernet2' => [], 'Ethernet3' => [], 'Port-Channel1' => ['hardware' => 'portChannel']]);

        self::assertSame(['Ethernet1'], $device->interface('Port-Channel1')->members->pluck('name'));
        self::assertSame(['Ethernet2'], $device->unattachedLagPorts->pluck('name'));
        self::assertSame(['Ethernet2: should be in a LAG but is not'], array_map(strval(...), $device->problems()));

        $lacp = $device->interface('Ethernet1')->lacp;
        self::assertTrue($lacp?->isWorking());
        self::assertSame([true, false], [$lacp->ours->isFast, $lacp->theirs->isFast]);
        self::assertSame(['00:1c:73:aa:bb:cc', 379, 313, 5, 6], [$lacp->partner, $lacp->partnerKey, $lacp->partnerPort, $lacp->pdusReceived, $lacp->pdusSent]);

        $lacp = $device->interface('Ethernet2')->lacp;
        self::assertFalse($lacp?->isWorking());
        self::assertSame([null, null, true], [$lacp->partner, $lacp->partnerKey, $lacp->ours->isDefaulted]);
        self::assertNull($device->interface('Ethernet3')->lacp);
    }

    public function testTrunksAndMacAddresses(): void
    {
        $device = self::open([
            'show vlan' => ['vlans' => [
                '10' => ['name' => 'ten', 'interfaces' => ['Ethernet1' => [], 'Ethernet2' => [], 'Cpu' => [], 'Vxlan1' => []]],
                '20' => ['name' => 'twenty', 'interfaces' => ['Ethernet2' => []]],
            ]],
            'show interfaces switchport' => ['switchports' => [
                'Ethernet1' => ['switchportInfo' => ['mode' => 'access', 'accessVlanId' => 10]],
                'Ethernet2' => ['switchportInfo' => ['mode' => 'trunk', 'trunkingNativeVlanId' => 20]],
            ]],
            'show mac address-table' => ['unicastTable' => ['tableEntries' => [
                ['vlanId' => 10, 'macAddress' => '00:1c:73:aa:bb:cc', 'entryType' => 'dynamic', 'interface' => 'Ethernet1'],
                ['vlanId' => 20, 'macAddress' => '001c.73aa.bbcd', 'entryType' => 'static', 'interface' => 'Router'],
            ]]],
        ], ['Ethernet1' => [], 'Ethernet2' => [], 'Vxlan1' => ['hardware' => 'vxlan']]);

        self::assertSame(['Ethernet2', 'Vxlan1'], $device->vlans[10]->tagged->pluck('name'));
        self::assertSame(['Ethernet1'], $device->vlans[10]->untagged->pluck('name'));
        self::assertSame(['Ethernet2'], $device->vlans[20]->untagged->pluck('name'), 'Its native VLAN');
        self::assertSame([['00:1c:73:aa:bb:cc', false], ['00:1c:73:aa:bb:cd', true]], array_map(fn ($entry) => [$entry->macAddress, $entry->isStatic], $device->macTable));
        self::assertNull($device->macTable[1]->interface);
        self::assertCount(1, $device->macTableFor(20));
    }

    public function testSpanningTree(): void
    {
        $tree = self::open([
            'show spanning-tree' => ['spanningTreeInstances' => ['MST0' => [
                'protocol' => 'mstp',
                'bridge' => ['priority' => 32768, 'systemIdExtension' => 0, 'macAddress' => '00:1c:73:00:00:02'],
                'rootBridge' => ['priority' => 4096, 'systemIdExtension' => 0, 'macAddress' => '00:1c:73:00:00:01'],
                'interfaces' => [
                    'Ethernet1' => ['state' => 'forwarding', 'role' => 'root', 'cost' => 2000],
                    'Ethernet2' => ['state' => 'discarding', 'role' => 'alternate', 'cost' => 2000],
                ],
            ]]],
        ], ['Ethernet1' => [], 'Ethernet2' => []])->spanningTree;

        self::assertSame([StpProtocol::Mstp, '00:1c:73:00:00:02', 32768], [$tree?->protocol, $tree?->bridge, $tree?->priority]);
        self::assertSame(['00:1c:73:00:00:01', 4096, 'Ethernet1'], [$tree->root, $tree->rootPriority, $tree->rootPort?->name]);
        self::assertFalse($tree->isRoot());
        self::assertSame([StpRole::Alternate, StpState::Blocking, 2000], [$tree->instances[0]->ports[2]->role, $tree->instances[0]->ports[2]->state, $tree->instances[0]->ports[2]->cost]);
    }

    public function testRouting(): void
    {
        $peer = fn (string $as, string $state, int $received = 0) => ['asn' => $as, 'peerState' => $state, 'prefixReceived' => $received, 'prefixAccepted' => 1, 'prefixAdvertised' => 2, 'upDownTime' => microtime(true) - 60, 'description' => 'a peer'];
        $device = self::open([
            'show ip bgp summary vrf all' => ['vrfs' => [
                'default' => ['asn' => '64500', 'routerId' => '192.0.2.1', 'peers' => [
                    '192.0.2.2' => $peer('1.10', 'Established', 5),
                    '192.0.2.3' => $peer('64501', 'Idle') + ['peerStateIdleReason' => 'Admin'],
                    '192.0.2.4' => $peer('64501', 'Active'),
                ]],
                'customers' => ['asn' => '64510', 'peers' => ['192.0.2.2' => $peer('64502', 'Established')]],
            ]],
            'show bgp evpn summary' => ['vrfs' => ['default' => ['asn' => '64500', 'peers' => ['192.0.2.2' => $peer('1.10', 'Established', 9)]]]],
            'show ip arp vrf all' => ['vrfs' => ['default' => ['ipV4Neighbors' => [
                ['address' => '192.0.2.9', 'hwAddress' => '001c.73aa.bbcc', 'interface' => 'Vlan10, Ethernet1', 'age' => 5],
                ['address' => '192.0.2.8', 'hwAddress' => '001c.73aa.bbcd', 'interface' => 'Vlan10'],
            ]]]],
            'show ipv6 interface' => ['interfaces' => ['Vlan10' => [
                'addresses' => [['address' => '2001:db8::1', 'subnet' => '2001:db8::/64']],
                'linkLocal' => ['address' => 'fe80::1', 'subnet' => 'fe80::/64'],
            ]]],
        ], ['Vlan10' => ['hardware' => 'vlan', 'interfaceAddress' => [[
            'primaryIp' => ['address' => '192.0.2.1', 'maskLen' => 24],
            'secondaryIpsOrderedList' => [['address' => '198.51.100.1', 'maskLen' => 25]],
            'virtualIp' => ['address' => '0.0.0.0', 'maskLen' => 0],
        ]]]]);

        $bgp = $device->bgp;
        self::assertSame([64500, '192.0.2.1'], [$bgp?->as, $bgp?->routerId]);
        self::assertSame(['192.0.2.2', '192.0.2.3', '192.0.2.4', '192.0.2.2 customers'], array_keys($bgp->sessions));
        $session = $bgp->sessions['192.0.2.2'];
        self::assertSame([65546, BgpState::Established, null], [$session->as, $session->state, $session->instance]);
        self::assertSame([5, 9], [$session->prefixes['ipv4 unicast']->received, $session->prefixes['l2vpn evpn']->received]);
        self::assertEqualsWithDelta(60, $session->stateFor, 2);
        self::assertFalse($bgp->sessions['192.0.2.3']->isEnabled);
        self::assertSame(['customers', 64510], [$bgp->sessions['192.0.2.2 customers']->instance, $bgp->sessions['192.0.2.2 customers']->localAs]);
        self::assertSame(['BGP session with 192.0.2.4 (AS64501): active'], array_map(strval(...), $device->problems()));

        self::assertSame([['192.0.2.9', '00:1c:73:aa:bb:cc', 'Vlan10', false], ['192.0.2.8', '00:1c:73:aa:bb:cd', 'Vlan10', true]], array_map(
            fn ($entry) => [$entry->ipAddress, $entry->macAddress, $entry->interface?->name, $entry->isStatic],
            $device->arpTable,
        ));
        self::assertSame(['192.0.2.1/24', '198.51.100.1/25', '2001:db8::1/64', 'fe80::1/64'], array_map(strval(...), $device->interface('Vlan10')->ipAddresses));
    }

    public function testNeighbours(): void
    {
        $device = self::open(['show lldp neighbors detail' => ['lldpNeighbors' => ['Ethernet1' => ['lldpNeighborInfo' => [
            [
                'chassisIdType' => 'macAddress',
                'chassisId' => '001c.73aa.bbcc',
                'systemName' => 'junos1',
                'systemCapabilities' => ['bridge' => true, 'router' => true, 'telephone' => false],
                'managementAddresses' => [['address' => '192.0.2.5']],
                // its ifIndex is the ID
                'neighborInterfaceInfo' => ['interfaceIdType' => 'local', 'interfaceId' => '"522"', 'interfaceDescription' => 'xe-0/0/1'],
            ],
            ['neighborInterfaceInfo' => ['interfaceIdType' => 'macAddress', 'interfaceId' => '"001c.73aa.bbcd"']],
        ]]]]], ['Ethernet1' => []]);

        [$junos, $server] = $device->interface('Ethernet1')->neighbours;
        self::assertSame(['junos1', 'xe-0/0/1', '522', '00:1c:73:aa:bb:cc', ['192.0.2.5']], [$junos->name, $junos->port, $junos->portId, $junos->chassisId, $junos->addresses]);
        self::assertSame([Capability::Bridge, Capability::Router], $junos->capabilities);
        self::assertSame([null, '00:1c:73:aa:bb:cd'], [$server->name, $server->portId]);
    }

    /**
     * Four 10G interfaces share one transceiver, and each has a lane. Ethernet2 is one interface with four.
     */
    public function testBreakouts(): void
    {
        $lane = fn (string $slot, float $rx) => ['slot' => $slot, 'mediaType' => '40GBASE-LR4', 'temperature' => 30.0, 'rxPower' => $rx, 'txPower' => 1.0, 'txBias' => 40.0];
        $device = self::open([
            'show inventory' => ['xcvrSlots' => ['1' => ['mfgName' => 'Example', 'modelName' => 'Q1'], '3' => ['mfgName' => 'Not Present', 'modelName' => '']]],
            'show interfaces transceiver detail' => ['interfaces' => [
                'Ethernet1/2' => $lane('Ethernet1', -2),
                'Ethernet1/1' => $lane('Ethernet1', -1),
                'Ethernet2/1' => $lane('Ethernet2', -3),
                'Ethernet2/2' => $lane('Ethernet2', -4),
                'Ethernet3/1' => [],
                'Ethernet4' => ['slot' => 'Ethernet4', 'mediaType' => '1000BASE-T'],
            ]],
        ], ['Ethernet1/1' => [], 'Ethernet1/2' => [], 'Ethernet2/1' => [], 'Ethernet3/1' => [], 'Ethernet4' => []]);

        $light = fn (string $name) => array_map(fn ($lane) => [$lane->number, $lane->rxPower?->value], $device->interface($name)->transceiver->lanes ?? []);
        self::assertSame([[1, -1.0]], $light('Ethernet1/1'));
        self::assertSame([[1, -2.0]], $light('Ethernet1/2'));
        self::assertSame([[1, -3.0], [2, -4.0]], $light('Ethernet2/1'));
        self::assertNull($device->interface('Ethernet3/1')->transceiver);
        self::assertSame([], $light('Ethernet4'), 'Copper');
        self::assertSame('Q1', $device->interface('Ethernet1/2')->transceiver?->model);
    }

    public function testProblems(): void
    {
        $device = self::open([
            'show interfaces status errdisabled' => ['interfaceStatuses' => ['Ethernet1' => ['causes' => ['bpduguard']]]],
            'show system environment all' => [
                'temperature' => ['tempSensors' => [['description' => 'Inlet', 'currentTemperature' => 71.5, 'overheatThreshold' => 65.0, 'criticalThreshold' => 80.0]]],
                'cooling' => ['fanTraySlots' => [['label' => '1', 'fans' => [['status' => 'failed', 'maxSpeed' => 10000, 'actualSpeed' => 0]]]]],
                'extra' => [['powerSupplies' => ['1' => ['state' => 'ok'], '2' => ['state' => 'powerLoss']]]],
            ],
        ], ['Ethernet1' => []]);

        self::assertSame(
            ['Fan Tray 1 Fan 1: failed', 'Inlet: temperature is 71.50 C', 'Ethernet1: disabled due to bpduguard'],
            array_map(strval(...), $device->problems()),
        );
        self::assertSame([HardwareStatus::Ok, HardwareStatus::Off], array_column($device->health->powerSupplies, 'status'));
    }

    public function testRates(): void
    {
        $at = fn (float $time, int $octets, float $cleared = 5.0) => self::open(
            ['show version' => ['bootupTimestamp' => 1000.0]],
            ['Ethernet1' => ['bandwidth' => 1_000_000_000, 'interfaceCounters' => ['inOctets' => $octets, 'counterRefreshTime' => $time, 'lastClear' => $cleared]]],
        )->interface('Ethernet1')->counters;

        self::assertSame([8000.0, 2.0], [$at(5002, 3000)->since($at(5000, 1000))?->inBps, $at(5002, 3000)->since($at(5000, 1000))->seconds]);
        self::assertNull($at(5002, 3000, 6.0)->since($at(5000, 1000)), 'Someone has cleared them');
    }

    private const array UP = ['lineProtocolStatus' => 'up'];

    /**
     * @param array<string, array<string, mixed>> $output By command
     * @param array<string, array<string, mixed>> $interfaces By name. These have an ifIndex from 1.
     */
    private static function open(array $output, array $interfaces): Device
    {
        $interfaces = array_map(fn (array $interface) => $interface + ['hardware' => 'ethernet', 'interfaceStatus' => 'connected'], $interfaces);

        return new Client(new FakeTransport($output + [
            'show interfaces' => ['interfaces' => $interfaces],
            'show snmp mib ifmib ifindex' => ['ifIndex' => array_combine(array_keys($interfaces), array_keys(array_fill(1, count($interfaces), null)))],
        ]))->device();
    }
}
