<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Network\BgpPrefixes;
use OpenSolutions\Parley\Network\BgpState;
use OpenSolutions\Parley\Network\MacTableEntry;
use OpenSolutions\Parley\Network\Memory;
use OpenSolutions\Parley\Network\Processor;
use OpenSolutions\Parley\Network\Vlan;
use OpenSolutions\Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiBgpVpnMib\HwBgpPeerAddrFamilyEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiBgpVpnMib\HwBgpPeerSessionExtEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiBgpVpnMib\HwBgpPeerStatisticEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiEntityExtentMib\HwEntityStateEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiEntityExtentMib\HwFanStatusEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiEntityExtentMib\HwOpticalModuleInfoEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiEntityExtentMib\HwPwrStatusEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiL2ifMib\HwL2IfEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiL2ifMib\HwL2IfHybridPortEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiL2ifMib\HwL2IfTrunkPortEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiL2mamMib\HwCfgMacAddrQueryEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiL2mamMib\HwdbDynFdbEntry;
use OpenSolutions\Parley\Snmp\Mib\HuaweiL2vlanMib\HwL2VlanMIBEntry;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

final class HuaweiTest extends TestCase
{
    private const array PORTS = [5 => 'GE0/0/1', 6 => 'GE0/0/2', 7 => 'GE0/0/3'];

    public function testMacTable(): void
    {
        $values = Values::device(
            Values::HUAWEI,
            self::PORTS,
            Values::table(HwdbDynFdbEntry::class, [
                '2.0.0.0.0.1.10.1.48' => ['fdbPort' => 5], // the name of its virtual switch is 0
                '2.0.0.0.0.2.20.1.48' => ['fdbPort' => 6],
            ]),
            // the other table has all of them
            Values::table(HwCfgMacAddrQueryEntry::class, [
                '10.1.48.1.48.0.2.0.0.0.0.1.1.1.48.1.48.0.0.0' => ['ifIndex' => 5],
                '10.1.48.1.48.0.2.0.0.0.0.3.1.1.48.1.48.0.0.0' => ['ifIndex' => 7],
            ]),
        );
        $device = Values::open($values);

        self::assertEquals([
            new MacTableEntry('02:00:00:00:00:01', 10, $device->interface('GE0/0/1')),
            new MacTableEntry('02:00:00:00:00:02', 20, $device->interface('GE0/0/2')),
            new MacTableEntry('02:00:00:00:00:03', 10, $device->interface('GE0/0/3'), true),
        ], $device->macTable);
        self::assertSame(['02:00:00:00:00:02'], array_column(Values::open($values)->macTableFor(20), 'macAddress'));
    }

    public function testVlans(): void
    {
        $device = Values::open(Values::device(
            Values::HUAWEI,
            self::PORTS,
            Values::table(HwL2VlanMIBEntry::class, [1 => ['descr' => 'VLAN 0001'], 10 => ['descr' => 'ten'], 3000 => ['descr' => 'three thousand']]),
            Values::table(HwL2IfEntry::class, [
                1 => ['portIfIndex' => 5, 'portType' => 2, 'pvid' => 10],
                2 => ['portIfIndex' => 6, 'portType' => 1, 'pvid' => 1],
                3 => ['portIfIndex' => 7, 'portType' => 3, 'pvid' => 1],
            ]),
            Values::table(HwL2IfTrunkPortEntry::class, [2 => ['allowPassVlanListLow' => Values::bits(256, 0, 1, 10, 20), 'allowPassVlanListHigh' => Values::bits(256, 2048, 3000)]]),
            Values::table(HwL2IfHybridPortEntry::class, [3 => ['taggedVlanListLow' => Values::bits(256, 0, 10), 'unTaggedVlanListLow' => Values::bits(256, 0, 1)]]),
        ));

        self::assertSame([
            1 => ['VLAN 0001', [], ['GE0/0/2', 'GE0/0/3']],
            10 => ['ten', ['GE0/0/2', 'GE0/0/3'], ['GE0/0/1']],
            3000 => ['three thousand', ['GE0/0/2'], []],
        ], array_map(fn (Vlan $v) => [$v->name, $v->tagged->pluck('name'), $v->untagged->pluck('name')], $device->vlans));
    }

    public function testBgp(): void
    {
        $bgp = Values::open(Values::device(
            Values::HUAWEI,
            [],
            Values::table(HwBgpPeerAddrFamilyEntry::class, [
                '0.1.1.1.4.192.0.2.2' => [
                    'vrfName' => 'Public',
                    'remoteAs' => 64501, 'remoteAddr' => new Value(ValueType::IpAddress, '198.51.100.2'), 'state' => 6, 'fsmEstablishedTime' => 60,
                    'lastError' => "\x05\0", 'adminStatus' => 2, 'prefixRcvCounter' => 9, 'prefixAdvCounter' => 7,
                ],
                '0.2.1.1.4.192.0.2.2' => ['remoteAs' => 64501, 'state' => 6, 'prefixRcvCounter' => 3, 'prefixAdvCounter' => 2],
                '4.1.1.1.4.192.0.2.2' => ['remoteAs' => 64999, 'state' => 1, 'vrfName' => 'customers'],
            ]),
            Values::table(HwBgpPeerStatisticEntry::class, ['0.0.1.4.192.0.2.2' => ['peerInUpdateMsgs' => 1], '0.0.4.192.0.2.2' => ['peerInUpdateMsgs' => 11, 'peerOutUpdateMsgs' => 12]]),
            Values::table(HwBgpPeerSessionExtEntry::class, ['0.1.4.192.0.2.2' => ['description' => 'a peer', 'localAddr' => "\xC0\0\x02\x01"]]),
        ))->bgp;

        self::assertSame(['192.0.2.2', '192.0.2.2 customers'], array_keys($bgp->sessions ?? []));
        $session = $bgp->sessions['192.0.2.2'];
        self::assertSame([64501, '198.51.100.2', '192.0.2.1', 'a peer', 60], [$session->as, $session->routerId, $session->localAddress, $session->description, $session->stateFor]);
        self::assertSame([BgpState::Established, true, 11, 12], [$session->state, $session->isEnabled, $session->updatesReceived, $session->updatesSent]);
        self::assertSame('Finite State Machine Error', $session->lastError);
        self::assertEquals(['ipv4 unicast' => new BgpPrefixes(9, null, 7), 'ipv6 unicast' => new BgpPrefixes(3, null, 2)], $session->prefixes);
        self::assertSame([64999, 'customers'], [$bgp->sessions['192.0.2.2 customers']->as, $bgp->sessions['192.0.2.2 customers']->instance]);
    }

    public function testHealth(): void
    {
        $health = Values::open(Values::device(
            Values::HUAWEI,
            [],
            Values::table(EntPhysicalEntry::class, [1 => ['name' => 'frame', 'class' => 3], 2 => ['name' => 'MPU Board 0', 'class' => 9], 3 => ['name' => 'GE0/0/1', 'class' => 10]]),
            Values::table(HwEntityStateEntry::class, [
                1 => ['entityCpuUsage' => 44, 'entityMemUsage' => 25, 'entityMemSize' => 4000, 'entityTemperature' => 40],
                2 => ['entityCpuUsage' => 44, 'entityMemUsage' => 25, 'entityMemSize' => 4000, 'entityTemperature' => 40, 'entityTemperatureThreshold' => 55],
                3 => ['entityCpuUsage' => 0, 'entityMemUsage' => 0, 'entityMemSize' => 0, 'entityTemperature' => 2147483647],
            ]),
            Values::table(HwFanStatusEntry::class, ['0.1' => ['present' => 1, 'state' => 1], '0.2' => ['present' => 1, 'state' => 2], '0.3' => ['present' => 2, 'state' => 2]]),
            Values::table(HwPwrStatusEntry::class, ['0.1' => ['present' => 1, 'state' => 1], '0.2' => ['present' => 1, 'state' => 2]]),
        ))->health;

        self::assertEquals([new Processor('MPU Board 0', 44)], $health->processors, 'Just once');
        self::assertEquals([new Memory('MPU Board 0', 1000, 4000)], $health->memory);
        self::assertSame(['40.00 C'], array_map(fn ($t) => (string) $t->reading, $health->temperatures));
        self::assertSame(['Fan 0/1 ok', 'Fan 0/2 failed', 'Fan 0/3 absent', 'Power supply 0/1 ok', 'Power supply 0/2 off'], array_map(
            fn ($part) => "$part->name {$part->status?->value}",
            [...$health->fans, ...$health->powerSupplies],
        ));
    }

    public function testTransceivers(): void
    {
        $optic = ['opticalTemperature' => 45, 'opticalVoltage' => 3306];
        $device = Values::open(Values::device(
            Values::HUAWEI,
            [5 => 'GE0/0/1', 6 => 'GE0/0/2', 7 => 'GE0/0/3', 8 => 'GE0/0/4'],
            Values::table(EntPhysicalEntry::class, array_map(fn (string $name) => ['name' => $name, 'class' => 10], [51 => 'GE0/0/1', 52 => 'GE0/0/2', 53 => 'GE0/0/3', 54 => 'GE0/0/4'])),
            Values::table(HwOpticalModuleInfoEntry::class, [
                51 => $optic + [
                    'opticalVenderName' => 'VENDOR', 'opticalVenderPn' => 'PN-1', 'opticalBiasCurrent' => 22236, 'opticalRxPower' => 78, 'opticalTxPower' => 252,
                    'opticalLaneBiasCurrent' => '22.24,22.30', 'opticalLaneRxPower' => '-1104.03,-900.00', 'opticalLaneTxPower' => '-597.39,-600.10',
                    'opticalRxLowThreshold' => -2697, 'opticalRxLowWarnThreshold' => -1, 'opticalRxHighWarnThreshold' => -1, 'opticalRxHighThreshold' => 99,
                ],
                52 => $optic + ['opticalBiasCurrent' => 5232, 'opticalRxPower' => 500, 'opticalTxPower' => 1000], // microwatts and microamps
                53 => $optic + ['opticalBiasCurrent' => 34, 'opticalRxPower' => -290, 'opticalTxPower' => 256], // hundredths of a dBm and milliamps
                54 => ['opticalTemperature' => -255, 'opticalVoltage' => -255, 'opticalRxPower' => -1, 'opticalTxPower' => -1], // empty
            ]),
        ));
        $lanes = fn (string $name) => array_map(fn ($l) => "$l->rxPower / $l->txPower / $l->bias", $device->interface($name)->transceiver->lanes ?? []);

        $first = $device->interface('GE0/0/1')->transceiver;
        self::assertSame(['VENDOR', 'PN-1', '45.00 C', '3.31 V'], [$first?->vendor, $first?->model, (string) $first?->temperature, (string) $first?->voltage]);
        self::assertSame(['-11.04 dBm / -5.97 dBm / 22.24 mA', '-9.00 dBm / -6.00 dBm / 22.30 mA'], $lanes('GE0/0/1'));
        self::assertSame([-26.97, null, null, 0.99], [$first->lanes[0]->rxPower?->lowAlarm, $first->lanes[0]->rxPower?->lowWarning, $first->lanes[0]->rxPower?->highWarning, $first->lanes[0]->rxPower?->highAlarm]);
        self::assertSame(['-3.01 dBm / 0.00 dBm / 5.23 mA'], $lanes('GE0/0/2'));
        self::assertSame(['-2.90 dBm / 2.56 dBm / 34.00 mA'], $lanes('GE0/0/3'));
        self::assertNull($device->interface('GE0/0/4')->transceiver);
    }
}
