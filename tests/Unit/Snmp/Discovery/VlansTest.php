<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Exception\TimeoutException;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\MacTableEntry;
use OpenSolutions\Parley\Network\Vlan;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\BridgeMib\Dot1dBasePortEntry;
use OpenSolutions\Parley\Snmp\Mib\BridgeMib\Dot1dTpFdbEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoVlanMembershipMib\VmMembershipEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VlanTrunkPortEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VtpVlanEntry;
use OpenSolutions\Parley\Snmp\Mib\ExtremeFdbMib\ExtremeFdbMacExosFdbEntry;
use OpenSolutions\Parley\Snmp\Mib\ExtremeVlanMib\ExtremeVlanIfEntry;
use OpenSolutions\Parley\Snmp\Mib\ExtremeVlanMib\ExtremeVlanOpaqueEntry;
use OpenSolutions\Parley\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortEntry;
use OpenSolutions\Parley\Snmp\Mib\JuniperL2aldMib\JnxL2aldVlanEntry;
use OpenSolutions\Parley\Snmp\Mib\JuniperVlanMib\JnxExVlanEntry;
use OpenSolutions\Parley\Snmp\Mib\QBridgeMib\Dot1qTpFdbEntry;
use OpenSolutions\Parley\Snmp\Mib\QBridgeMib\Dot1qVlanCurrentEntry;
use OpenSolutions\Parley\Snmp\Mib\QBridgeMib\Dot1qVlanStaticEntry;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Snmp\Transport\Transport;
use OpenSolutions\Parley\Snmp\Transport\VlanTransport;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

final class VlansTest extends TestCase
{
    private const array PORTS = [501 => 'et1', 502 => 'et2', 503 => 'et3'];

    public function testStandard(): void
    {
        $device = Values::open(Values::device(
            Values::OTHER,
            self::PORTS,
            self::bridgePorts(),
            Values::table(Dot1qVlanStaticEntry::class, [
                10 => ['staticName' => 'ten', 'staticEgressPorts' => "\xFF", 'staticUntaggedPorts' => "\xFF"],
                30 => ['staticName' => 'unused', 'staticEgressPorts' => "\x20", 'staticUntaggedPorts' => "\0"],
            ]),
            Values::table(Dot1qVlanCurrentEntry::class, [
                '0.10' => ['fdbId' => 10, 'currentEgressPorts' => "\xC0", 'currentUntaggedPorts' => "\x80"],
                '99.20' => ['fdbId' => 20, 'currentEgressPorts' => "\x40", 'currentUntaggedPorts' => "\0"],
            ]),
        ));

        self::assertSame([
            10 => ['ten', ['et2'], ['et1']],
            20 => [null, ['et2'], []],
            30 => ['unused', ['et3'], []],
        ], self::vlans($device));

        $vlan = $device->vlans[10];
        self::assertSame(10, $vlan->id);
        self::assertEqualsCanonicalizing(['et1', 'et2'], $vlan->interfaces->pluck('name'));
        self::assertSame($vlan, $device->interface('et1')->untaggedVlan);
        self::assertSame([], $device->interface('et1')->taggedVlans);
        self::assertNull($device->interface('et2')->untaggedVlan);
        self::assertSame([10, 20], array_keys($device->interface('et2')->taggedVlans));
    }

    public function testJunosHasItsOwnNumbers(): void
    {
        $static = Values::table(Dot1qVlanStaticEntry::class, [
            3 => ['staticName' => 'peering', 'staticEgressPorts' => '1,2', 'staticUntaggedPorts' => '1'],
            4 => ['staticName' => 'other', 'staticEgressPorts' => "\x20", 'staticUntaggedPorts' => "\x20"],
        ]);
        $expected = [10 => ['peering', ['et2'], ['et1']], 20 => ['other', [], ['et3']]];

        foreach ([JnxL2aldVlanEntry::class, JnxExVlanEntry::class] as $theirs) {
            $device = Values::open(Values::device(Values::JUNIPER, self::PORTS, self::bridgePorts(), $static, Values::table($theirs, [
                3 => ['name' => 'peering', 'tag' => 10],
                4 => ['name' => 'other', 'tag' => 20],
            ])));
            self::assertSame($expected, self::vlans($device));
        }

        // or the IDs, with those added to the names
        $device = Values::open(Values::device(Values::JUNIPER, self::PORTS, self::bridgePorts(), Values::table(Dot1qVlanStaticEntry::class, [
            10 => ['staticName' => 'peering+10', 'staticEgressPorts' => "\x80", 'staticUntaggedPorts' => "\0"],
        ]), Values::table(JnxL2aldVlanEntry::class, [3 => ['name' => 'peering', 'tag' => 10], 10 => ['name' => 'other', 'tag' => 20]])));
        self::assertSame([10 => ['peering', ['et1'], []], 20 => ['other', [], []]], self::vlans($device), 'The other is only in its own MIB');
    }

    public function testCisco(): void
    {
        $device = Values::open(Values::device(
            Values::CISCO,
            self::PORTS,
            Values::table(VtpVlanEntry::class, [
                '1.1' => ['type' => 1, 'name' => 'default'],
                '1.10' => ['type' => 1, 'name' => 'ten'],
                '1.3000' => ['type' => 1, 'name' => 'three thousand'],
                '1.1002' => ['type' => 2, 'name' => 'fddi-default'],
            ]),
            Values::table(VmMembershipEntry::class, [501 => ['vlanType' => 1, 'vlan' => 10]]),
            Values::table(VlanTrunkPortEntry::class, [
                501 => self::trunk(2),
                502 => self::trunk(1),
            ]),
        ));

        self::assertSame([
            1 => ['default', [], ['et2']],
            10 => ['ten', ['et2'], ['et1']],
            3000 => ['three thousand', ['et2'], []],
        ], self::vlans($device));
    }

    public function testExtreme(): void
    {
        $device = Values::open(Values::device(
            Values::EXTREME,
            [1001 => '1:1', 1002 => '1:2', 2002 => '2:2'],
            Values::table(ExtremeVlanIfEntry::class, [
                1000005 => ['descr' => 'ten', 'vlanId' => 10],
                1000006 => ['descr' => 'a virtual router', 'vlanId' => 0],
            ]),
            Values::table(ExtremeVlanOpaqueEntry::class, [
                '1000005.1' => ['taggedPorts' => "\x40", 'untaggedPorts' => "\x80"],
                '1000005.2' => ['taggedPorts' => "\0", 'untaggedPorts' => "\x40"],
            ]),
        ));

        self::assertSame([10 => ['ten', ['1:2'], ['1:1', '2:2']]], self::vlans($device));
    }

    public function testMacTable(): void
    {
        $device = Values::open(Values::device(
            Values::OTHER,
            self::PORTS,
            self::bridgePorts(),
            Values::table(Dot1qVlanCurrentEntry::class, [
                '0.10' => ['fdbId' => 1],
                '99.10' => ['fdbId' => 1], // again, from when it last changed
                '0.20' => ['fdbId' => 2],
                '0.30' => ['fdbId' => 2],
            ]),
            Values::table(Dot1qTpFdbEntry::class, [
                '1.2.0.0.0.0.1' => ['port' => 1, 'status' => 3],
                '1.2.0.0.0.0.2' => ['port' => 2, 'status' => 5],
                '1.2.0.0.0.0.3' => ['port' => 0, 'status' => 4], // its own
                '1.2.0.0.0.0.4' => ['port' => 1, 'status' => 2],
                '2.2.0.0.0.0.5' => ['port' => 9, 'status' => 3], // two VLANs have this table
                '40.2.0.0.0.0.6' => ['port' => 3, 'status' => 3], // nothing says whose this is
                '1.2.0.0.0.0.7' => ['port' => 1], // some do not have the status
                '1.2.0.0.0.0.8' => ['port' => 0],
                '1.6.2.0.0.0.0.9' => ['port' => 1, 'status' => 3], // some have the length first
            ]),
        ));

        self::assertEquals(new MacTableEntry('02:00:00:00:00:01', 10, $device->interface('et1')), $device->macTable[0]);
        self::assertSame(['01 et1 10', '02 et2 10 static', '05  ?', '06 et3 40', '07 et1 10', '09 et1 10'], self::describe($device->macTable));

        self::assertSame(['06 et3 40'], self::describe($device->macTableFor(40)));
        self::assertSame(['05  ?'], self::describe($device->macTableFor(20)), 'Which may be in this or the other');
        self::assertSame(['01', '07', '09'], array_map(fn ($e) => substr($e->macAddress, -2), $device->interface('et1')->macTable));
    }

    public function testMacTableOfOneVlan(): void
    {
        $values = Values::device(
            Values::OTHER,
            self::PORTS,
            self::bridgePorts(),
            Values::table(Dot1qVlanCurrentEntry::class, ['0.10' => ['fdbId' => 1], '0.20' => ['fdbId' => 2]]),
            Values::table(Dot1qTpFdbEntry::class, [
                '1.2.0.0.0.0.1' => ['port' => 1, 'status' => 3],
                '2.2.0.0.0.0.2' => ['port' => 2, 'status' => 3],
                '10.2.0.0.0.0.3' => ['port' => 2, 'status' => 3],
            ]),
        );
        $transport = new ReplayTransport($values);
        $device = new Client($transport)->device();

        self::assertSame(['01 et1 10', '03 et2 10'], self::describe($device->macTableFor(10)));
        self::assertContains('walk ' . Dot1qTpFdbEntry::COLUMNS['port'] . '.1', $transport->queries);
        self::assertNotContains('walk ' . Dot1qTpFdbEntry::COLUMNS['port'], $transport->queries, 'Just that VLAN');
        self::assertSame(['01 et1 10', '02 et2 20', '03 et2 10'], self::describe($device->macTable));
        $before = count($transport->queries);
        self::assertSame(['02 et2 20'], self::describe($device->macTableFor(20)));
        self::assertCount($before, $transport->queries, 'We already have them');

        // HP Comware does not answer for part of the table
        $comware = new class (new ReplayTransport($values)) implements Transport {
            public function __construct(private readonly ReplayTransport $replay)
            {
            }

            public function get(array $oids): array
            {
                return $this->replay->get($oids);
            }

            public function walk(string $oid): array
            {
                return preg_match('/^1\.3\.6\.1\.2\.1\.17\.7\.1\.2\.2\.1\.\d+\.\d+$/', $oid) === 1 ? [] : $this->replay->walk($oid);
            }

            public function set(array $values): void
            {
            }
        };
        self::assertSame(['01 et1 10', '03 et2 10'], self::describe(new Client($comware)->device()->macTableFor(10)));
    }

    /**
     * Dell FTOS has nothing to say which VLAN a table is for, as it is just the VLAN ID
     */
    public function testMacTableWithoutAMapping(): void
    {
        $values = Values::device(Values::OTHER, [501 => 'Te 0/1', 601 => 'Port-channel 1'], Values::table(Dot1dBasePortEntry::class, [
            1 => ['portIfIndex' => 501],
            2 => ['portIfIndex' => 601],
        ]), Values::table(Dot1qTpFdbEntry::class, [
            '10.2.0.0.0.0.1' => ['port' => 2, 'status' => 3],
            '20.2.0.0.0.0.2' => ['port' => 1, 'status' => 3],
        ]));

        self::assertSame(['01 Port-channel 1 10', '02 Te 0/1 20'], self::describe(Values::open($values)->macTable));
        self::assertSame(['01 Port-channel 1 10'], self::describe(Values::open($values)->macTableFor(10)));
    }

    /**
     * Before ELS, with it, and an older version of that. What learns the addresses is a unit, but we give the port.
     */
    public function testMacTableOfJunos(): void
    {
        $tables = [
            [JnxExVlanEntry::class, ['tag' => 10], 3],
            [JnxL2aldVlanEntry::class, ['tag' => 10, 'fdbId' => 77], 77],
            [JnxL2aldVlanEntry::class, ['tag' => 10], 3 << 16],
        ];
        foreach ($tables as [$theirs, $vlan, $id]) {
            $values = Values::device(
                Values::JUNIPER,
                [501 => 'xe-0/0/1', 502 => 'xe-0/0/1.0', 503 => 'ae1', 504 => 'ae1.0'],
                Values::table(Dot1dBasePortEntry::class, [1 => ['portIfIndex' => 502], 2 => ['portIfIndex' => 504]]),
                Values::table($theirs, [3 => $vlan]),
                Values::table(Dot1qTpFdbEntry::class, [
                    "$id.2.0.0.0.0.1" => ['port' => 1, 'status' => 3],
                    "$id.2.0.0.0.0.2" => ['port' => 2, 'status' => 3],
                ]),
            );

            self::assertSame(['01 xe-0/0/1 10', '02 ae1 10'], self::describe(Values::open($values)->macTable));
            self::assertSame(['01 xe-0/0/1 10', '02 ae1 10'], self::describe(Values::open($values)->macTableFor(10)));
            self::assertSame([], Values::open($values)->macTableFor(20));
        }
    }

    /**
     * BRIDGE-MIB does not have the VLAN, but there is no doubt if a port is in just one
     */
    public function testMacTableWithoutVlans(): void
    {
        $values = Values::device(Values::OTHER, self::PORTS, self::bridgePorts(), self::mac(1, 1), self::mac(2, 2), self::mac(3, 3));
        self::assertSame(['01 et1 ?', '02 et2 ?', '03 et3 ?'], self::describe(Values::open($values)->macTable));

        $values += Values::table(Dot1qVlanStaticEntry::class, [
            10 => ['staticEgressPorts' => "\xC0", 'staticUntaggedPorts' => "\x80"],
            20 => ['staticEgressPorts' => "\x40", 'staticUntaggedPorts' => "\0"],
        ]);
        self::assertSame(['01 et1 10', '02 et2 ?', '03 et3 ?'], self::describe(Values::open($values)->macTable));
        self::assertSame(['02 et2 ?', '03 et3 ?'], self::describe(Values::open($values)->macTableFor(20)));
    }

    /**
     * Some number the rows rather than having the address in the index, and some do not number ports
     */
    public function testMacTableWithOddIndexes(): void
    {
        $device = Values::open(Values::device(Values::OTHER, self::PORTS, Values::table(Dot1dTpFdbEntry::class, [
            1 => ['address' => "\x02\0\0\0\0\x01", 'port' => 501, 'status' => 3],
            2 => ['port' => 502, 'status' => 3],
        ])));

        self::assertSame(['01 et1 ?'], self::describe($device->macTable));

        $device = Values::open(Values::device(Values::OTHER, self::PORTS, Values::table(Dot1dTpFdbEntry::class, [
            '6.2.0.0.0.0.3' => ['port' => 503, 'status' => 3],
        ])));
        self::assertSame(['03 et3 ?'], self::describe($device->macTable));
    }

    public function testMacTableOfExtreme(): void
    {
        $device = Values::open(Values::device(
            Values::EXTREME,
            [1001 => '1:1', 1049 => '1:49'],
            self::mac(9, 1),
            Values::table(ExtremeVlanIfEntry::class, [1000005 => ['vlanId' => 10], 1000006 => ['vlanId' => 20]]),
            Values::table(ExtremeFdbMacExosFdbEntry::class, [
                '2.0.0.0.0.1.1000005' => ['portIfIndex' => 1001, 'status' => 3],
                '2.0.0.0.0.2.1000006' => ['portIfIndex' => 1049, 'status' => 3],
                '2.0.0.0.0.3.1000006' => ['portIfIndex' => 0, 'status' => 4],
            ]),
        ));

        self::assertSame(['01 1:1 10', '02 1:49 20'], self::describe($device->macTable));
        self::assertSame(['02 1:49 20'], self::describe($device->macTableFor(20)));
    }

    /**
     * Ports in a LAG do not learn anything themselves
     */
    public function testMacTableOfALag(): void
    {
        $device = Values::open(Values::device(
            Values::OTHER,
            [501 => 'et1', 502 => 'et2', 601 => 'po1'],
            Values::table(Dot1dBasePortEntry::class, [1 => ['portIfIndex' => 501], 2 => ['portIfIndex' => 601]]),
            Values::table(Dot3adAggPortEntry::class, [502 => ['attachedAggID' => 601, 'aggregateOrIndividual' => 1]]),
            self::mac(1, 1),
            self::mac(2, 2),
        ));

        self::assertSame(['01 et1 ?'], self::describe($device->interface('et1')->macTable));
        self::assertSame(['02 po1 ?'], self::describe($device->interface('et2')->macTable));
        self::assertSame(['02 po1 ?'], self::describe($device->interface('po1')->macTable));
    }

    /**
     * Each VLAN has a copy of the MIB, including its own port numbers
     */
    public function testMacTableOfCisco(): void
    {
        $values = Values::device(Values::CISCO, self::PORTS, Values::table(VtpVlanEntry::class, [
            '1.1' => ['type' => 1, 'state' => 1],
            '1.10' => ['type' => 1, 'state' => 1],
            '1.20' => ['type' => 1, 'state' => 2],
            '1.1002' => ['type' => 2, 'state' => 1],
        ]), self::bridgePorts(), self::mac(1, 1));

        $transport = new ReplayTransport($values, [
            1 => self::bridgePorts() + self::mac(1, 1),
            10 => Values::table(Dot1dBasePortEntry::class, [1 => ['portIfIndex' => 503]]) + self::mac(2, 1),
        ]);
        $device = new Client($transport)->device();

        self::assertEquals([
            new MacTableEntry('02:00:00:00:00:01', 1, $device->interface('et1')),
            new MacTableEntry('02:00:00:00:00:02', 10, $device->interface('et3')),
        ], $device->macTable);
        self::assertSame(['vlan 1', 'vlan 10'], array_values(preg_grep('/^vlan/', $transport->queries)), 'Just those which are in use');

        // this does not need the VLAN to be in its list
        self::assertSame(['02 et3 10'], self::describe(new Client($transport)->device()->macTableFor(10)));
        self::assertSame([], self::describe(new Client(new ReplayTransport(Values::device(Values::CISCO, self::PORTS)))->device()->macTableFor(10)));
    }

    /**
     * Not everything that Cisco sell has those copies, and what does not would never answer for them
     */
    public function testMacTableOfOtherCiscos(): void
    {
        $transport = new ReplayTransport(array_merge(Values::device(Values::CISCO, self::PORTS, self::bridgePorts(), Values::table(Dot1qTpFdbEntry::class, [
            '10.2.0.0.0.0.1' => ['port' => 1, 'status' => 3],
        ])), ['1.3.6.1.2.1.1.1.0' => new Value(ValueType::OctetString, 'SG350-28 28-Port Gigabit Managed Switch')]));

        self::assertSame(['01 et1 10'], self::describe(new Client($transport)->device()->macTableFor(10)));
        self::assertSame([], preg_grep('/^vlan/', $transport->queries));
    }

    public function testDoesNotWaitForEveryVlanOfACiscoWhichDoesNotAnswer(): void
    {
        $values = Values::device(Values::CISCO, [], Values::table(VtpVlanEntry::class, [
            '1.1' => ['type' => 1, 'state' => 1],
            '1.10' => ['type' => 1, 'state' => 1],
            '1.20' => ['type' => 1, 'state' => 1],
            '1.30' => ['type' => 1, 'state' => 1],
        ]));
        $transport = new class (new ReplayTransport($values)) implements VlanTransport {
            public int $vlans = 0;

            public function __construct(private readonly ReplayTransport $replay, private readonly bool $isVlan = false)
            {
            }

            public function get(array $oids): array
            {
                return $this->replay->get($oids);
            }

            public function walk(string $oid): array
            {
                return $this->isVlan ? throw new TimeoutException('No response') : $this->replay->walk($oid);
            }

            public function set(array $values): void
            {
            }

            public function forVlan(int $vlan): Transport
            {
                $this->vlans++;

                return new self($this->replay, true);
            }
        };

        try {
            new Client($transport)->device()->macTable;
            self::fail('Expected a timeout');
        } catch (TimeoutException) {
            self::assertSame(3, $transport->vlans);
        }
    }

    /**
     * @param list<MacTableEntry> $entries
     * @return list<string> For example: 01 et1 10
     */
    private static function describe(array $entries): array
    {
        return array_map(fn (MacTableEntry $e) => substr($e->macAddress, -2) . " {$e->interface?->name} " . ($e->vlan ?? '?') . ($e->isStatic ? ' static' : ''), $entries);
    }

    /** @return array<int, array{?string, list<string>, list<string>}> The name, tagged and untagged ports */
    private static function vlans(Device $device): array
    {
        return array_map(fn (Vlan $v) => [$v->name, $v->tagged->pluck('name'), $v->untagged->pluck('name')], $device->vlans);
    }

    private static function bridgePorts(): array
    {
        return Values::table(Dot1dBasePortEntry::class, [1 => ['portIfIndex' => 501], 2 => ['portIfIndex' => 502], 3 => ['portIfIndex' => 503]]);
    }

    private static function mac(int $last, int $port): array
    {
        return Values::table(Dot1dTpFdbEntry::class, ["2.0.0.0.0.$last" => ['address' => "\x02\0\0\0\0" . chr($last), 'port' => $port, 'status' => 3]]);
    }

    private static function trunk(int $status): array
    {
        return [
            'vlanTrunkPortVlansEnabled' => str_repeat("\xFF", 128),
            'vlanTrunkPortVlansEnabled3k' => Values::bits(128, 2048, 3000),
            'vlanTrunkPortNativeVlan' => 1,
            'vlanTrunkPortDynamicStatus' => $status,
        ];
    }
}
