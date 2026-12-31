<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Network\BgpPrefixes;
use OpenSolutions\Parley\Network\BgpState;
use OpenSolutions\Parley\Network\Capability;
use OpenSolutions\Parley\Network\HardwarePart;
use OpenSolutions\Parley\Network\MacTableEntry;
use OpenSolutions\Parley\Network\Memory;
use OpenSolutions\Parley\Network\Processor;
use OpenSolutions\Parley\Network\ReadingStatus;
use OpenSolutions\Parley\Snmp\Mib\Bgp4Mib;
use OpenSolutions\Parley\Snmp\Mib\Bgp4Mib\BgpPeerEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraBgpMib\TBgpPeerNgEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraChassisMib\TmnxHwEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraLldpMib\TmnxLldpRemEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraLldpMib\TmnxLldpRemManAddrEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraPortMib\TmnxDDMLaneEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraPortMib\TmnxDigitalDiagMonitorEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraPortMib\TmnxPortEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraSapMib\SapBaseInfoEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraServMib\SvcBaseInfoEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraServMib\TlsFdbInfoEntry;
use OpenSolutions\Parley\Snmp\Mib\TimetraSystemMib;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * SR OS, which has its own version of nearly everything
 */
final class NokiaTest extends TestCase
{
    private const array PORTS = [101 => '1/1/1', 102 => '1/1/2', 1342177281 => 'lag-1'];

    public function testMacTable(): void
    {
        $sap = ['locale' => 1, 'type' => 2];
        $values = Values::device(Values::NOKIA, self::PORTS, Values::table(TlsFdbInfoEntry::class, [
            '7.2.0.0.0.0.1' => $sap + ['portId' => 101, 'encapValue' => 10],
            '7.2.0.0.0.0.2' => ['type' => 1] + $sap + ['portId' => 1342177281, 'encapValue' => 20 << 16 | 10], // with two tags
            '7.2.0.0.0.0.3' => $sap + ['portId' => 102, 'encapValue' => 0],
            '8.2.0.0.0.0.4' => ['locale' => 2, 'type' => 2, 'portId' => 0, 'encapValue' => 0], // on another router
        ]));
        $device = Values::open($values);

        self::assertEquals([
            new MacTableEntry('02:00:00:00:00:01', 10, $device->interface('1/1/1')),
            new MacTableEntry('02:00:00:00:00:02', 10, $device->interface('lag-1'), true),
            new MacTableEntry('02:00:00:00:00:03', null, $device->interface('1/1/2')),
        ], $device->macTable);
        self::assertCount(2, Values::open($values)->macTableFor(10));
    }

    #[TestWith([0, null], 'none')]
    #[TestWith([10, 10])]
    #[TestWith([4095, null], 'any')]
    #[TestWith([20 << 16 | 10, 10], 'the outer tag of two')]
    #[TestWith([0x8000000A, 10], 'with the bit for the control plane')]
    #[TestWith([0x0FFF800A, 10], 'the same, with two tags')]
    #[TestWith([0x80001000, null], 'null.null')]
    public function testTags(int $encapsulation, ?int $expected): void
    {
        $vlans = Values::open(Values::device(Values::NOKIA, self::PORTS, Values::table(SapBaseInfoEntry::class, ["7.101.$encapsulation" => ['type' => 4]])))->vlans;

        self::assertSame($expected === null ? [] : [$expected], array_keys($vlans));
    }

    public function testVlans(): void
    {
        $vlans = Values::open(Values::device(
            Values::NOKIA,
            self::PORTS,
            Values::table(SapBaseInfoEntry::class, ['7.101.10' => ['type' => 4], '7.102.10' => ['type' => 4], '7.102.20' => ['type' => 4], '8.101.20' => ['type' => 4]]),
            Values::table(SvcBaseInfoEntry::class, [7 => ['name' => 'peering'], 8 => ['name' => 'other']]),
        ))->vlans;

        self::assertSame(['peering', null], [$vlans[10]->name, $vlans[20]->name], 'Two services use the second');
        self::assertSame(['1/1/1', '1/1/2'], $vlans[10]->tagged->pluck('name'));
        self::assertSame([], $vlans[10]->untagged->pluck('name'));
    }

    public function testNeighbours(): void
    {
        $remote = [
            'chassisIdSubtype' => 4,
            'chassisId' => "\x02\0\0\0\0\x09",
            'portIdSubtype' => 7,
            'portId' => '35717120',
            'portDesc' => '1/1/5, 10-Gig Ethernet, "to router1"',
            'sysName' => 'router2',
            'sysCapEnabled' => "\x08",
        ];
        $device = Values::open(Values::device(
            Values::NOKIA,
            self::PORTS,
            // the same one, sent to two of LLDP's addresses
            Values::table(TmnxLldpRemEntry::class, ['55.101.1.3' => $remote, '56.101.2.4' => $remote, '57.102.1.5' => ['sysName' => 'router3'] + $remote]),
            Values::table(TmnxLldpRemManAddrEntry::class, ['55.101.1.3.1.4.192.0.2.2' => ['addrIfSubtype' => 2]]),
        ));

        self::assertCount(1, $device->interface('1/1/1')->neighbours);
        $neighbour = $device->interface('1/1/1')->neighbours[0];
        self::assertSame(['router2', '1/1/5', '35717120', ['192.0.2.2']], [$neighbour->name, $neighbour->port, $neighbour->portId, $neighbour->addresses]);
        self::assertTrue($neighbour->is(Capability::Router));
        self::assertSame('router3', $device->interface('1/1/2')->neighbours[0]->name);
    }

    public function testBgp(): void
    {
        $peer = ['ngConnState' => 6, 'ngShutdown' => 2, 'ngPeerAS4Byte' => 4_200_000_000, 'ngLocalAS4Byte' => 0, 'ngDescription' => 'a peer'];
        $bgp = Values::open(Values::device(
            Values::NOKIA,
            [],
            Values::objects(Bgp4Mib::OBJECTS, ['bgpLocalAs' => 64500]),
            Values::table(BgpPeerEntry::class, ['192.0.2.2' => ['identifier' => new Value(ValueType::IpAddress, '198.51.100.2'), 'fsmEstablishedTime' => 60]]),
            Values::table(TBgpPeerNgEntry::class, [
                '1.1.4.192.0.2.2' => $peer + ['ngPeerGroup' => 'peers', 'ngOperReceivedPrefixes' => 5, 'ngOperSentPrefixes' => 3, 'ngOperV6ReceivedPrefixes' => 0],
                '1.2.16.32.1.13.184.0.0.0.0.0.0.0.0.0.0.0.2' => ['ngConnState' => 3, 'ngShutdown' => 1] + $peer,
                '2.1.4.192.0.2.2' => ['ngLocalAS4Byte' => 64999] + $peer,
            ]),
        ))->bgp;

        self::assertSame(['192.0.2.2', '2001:db8::2', '192.0.2.2 2'], array_keys($bgp->sessions ?? []));
        [$first, $second, $third] = array_values($bgp->sessions);
        self::assertSame([4_200_000_000, 64500, '198.51.100.2', 60, 'a peer', null], [$first->as, $first->localAs, $first->routerId, $first->stateFor, $first->description, $first->instance]);
        self::assertEquals(['ipv4 unicast' => new BgpPrefixes(5, null, 3)], $first->prefixes);
        self::assertSame([BgpState::Active, false], [$second->state, $second->isEnabled]);
        self::assertSame(['2', 64999, null], [$third->instance, $third->localAs, $third->routerId], 'Another session with the same address');
    }

    public function testHealth(): void
    {
        $health = Values::open(Values::device(
            Values::NOKIA,
            [],
            Values::objects(TimetraSystemMib::OBJECTS, [
                'sgiCpuUsage' => 7,
                'sgiKbMemoryPoolAllocated' => new Value(ValueType::Counter64, 1000),
                'sgiKbMemoryAvailable' => new Value(ValueType::Counter64, 3000),
            ]),
            Values::table(TmnxHwEntry::class, [
                '1.1' => ['class' => 8, 'name' => 'Slot 1', 'operState' => 2, 'tempSensor' => 1, 'temperature' => 45, 'tempThreshold' => 80],
                '1.2' => ['class' => 6, 'name' => 'Fan 1', 'operState' => 2, 'tempSensor' => 2, 'temperature' => -128],
                '1.3' => ['class' => 5, 'name' => 'Power Supply 1', 'operState' => 5],
            ]),
        ))->health;

        self::assertSame(['Slot 1', '45.00 C', ReadingStatus::Ok], [$health->temperatures[0]->name, (string) $health->temperatures[0]->reading, $health->temperatures[0]->reading->status]);
        self::assertCount(1, $health->temperatures);
        self::assertSame(['Fan 1', 'Power Supply 1'], array_map(fn (HardwarePart $p) => $p->name, [...$health->fans, ...$health->powerSupplies]));
        self::assertSame(['Power Supply 1'], array_column($health->problems(), 'name'));
        self::assertEquals([new Processor('System', 7)], $health->processors);
        self::assertEquals([new Memory('System', 1000 * 1024, 4000 * 1024)], $health->memory);
    }

    public function testTransceivers(): void
    {
        $empty = ['temperature' => 0, 'supplyVoltage' => 0, 'txBiasCurrent' => 0, 'txOutputPower' => 0, 'rxOpticalPower' => 0];
        $device = Values::open(Values::device(
            Values::NOKIA,
            [101 => '1/1/1', 102 => '1/1/2', 103 => '1/1/c1', 104 => '1/1/c1/1', 105 => '1/1/c1/2', 106 => '1/1/3'],
            Values::table(TmnxPortEntry::class, ['1.101' => ['transceiverModelNumber' => 'MODEL-1', 'sfpVendorSerialNum' => 'S1 ']]),
            Values::table(TmnxDigitalDiagMonitorEntry::class, [
                '1.101' => [
                    'temperature' => 11037, 'supplyVoltage' => 32000, 'txBiasCurrent' => 19402, 'txOutputPower' => 4674, 'rxOpticalPower' => 5425,
                    'rxOpticalPowerLowAlarm' => 250, 'rxOpticalPowerLowWarning' => 316, 'rxOpticalPowerHiWarning' => 16000, 'rxOpticalPowerHiAlarm' => 20000,
                ],
                '1.102' => $empty,
                '1.103' => ['temperature' => 8368, 'supplyVoltage' => 32905] + $empty,
                '1.106' => ['temperature' => 8368, 'supplyVoltage' => 32905] + $empty, // copper
            ]),
            Values::table(TmnxDDMLaneEntry::class, [
                '1.103.2' => ['txBiasCurrent' => 39490, 'txOutputPower' => 15474, 'rxOpticalPower' => 0, 'rxOpticalPwrLowAlarm' => 1288],
                '1.103.1' => ['txBiasCurrent' => 39490, 'txOutputPower' => 15474, 'rxOpticalPower' => 16102],
            ]),
        ));

        $sfp = $device->interface('1/1/1')->transceiver;
        self::assertSame(['MODEL-1', 'S1', '43.11 C', '3.20 V'], [$sfp?->model, $sfp?->serialNumber, (string) $sfp?->temperature, (string) $sfp?->voltage]);
        self::assertSame(['-2.66 dBm', '-3.30 dBm', '38.80 mA'], [(string) $sfp->lanes[0]->rxPower, (string) $sfp->lanes[0]->txPower, (string) $sfp->lanes[0]->bias]);
        self::assertSame([-16.02, 3.01, ReadingStatus::Ok], [$sfp->lanes[0]->rxPower?->lowAlarm, $sfp->lanes[0]->rxPower?->highAlarm, $sfp->lanes[0]->rxPower?->status]);

        self::assertNull($device->interface('1/1/2')->transceiver);
        self::assertSame([], $device->interface('1/1/3')->transceiver?->lanes);

        // which is broken out in to two ports
        $qsfp = $device->interface('1/1/c1')->transceiver;
        self::assertSame(['2.07 dBm', '-40.00 dBm'], array_map(fn ($lane) => (string) $lane->rxPower, $qsfp->lanes ?? []));
        self::assertSame(ReadingStatus::Alarm, $qsfp->lanes[1]->rxPower?->status);
        self::assertSame($qsfp, $device->interface('1/1/c1/2')->transceiver);
    }
}
