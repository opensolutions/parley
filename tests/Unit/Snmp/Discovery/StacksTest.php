<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Snmp\Discovery;

use Parley\Network\StackRole;
use Parley\Snmp\Mib\CiscoStackwiseMib\CswStackPortInfoEntry;
use Parley\Snmp\Mib\CiscoStackwiseMib\CswSwitchInfoEntry;
use Parley\Snmp\Mib\CiscoVpcMib\CVpcPeerKeepAliveEntry;
use Parley\Snmp\Mib\CiscoVpcMib\CVpcStatusHostLinkEntry;
use Parley\Snmp\Mib\CiscoVpcMib\CVpcStatusPeerLinkEntry;
use Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use Parley\Snmp\Mib\IfMib\IfEntry;
use Parley\Snmp\Mib\JuniperVirtualchassisMib\JnxVirtualChassisMemberEntry;
use Parley\Snmp\Mib\JuniperVirtualchassisMib\JnxVirtualChassisPortEntry;
use PHPUnit\Framework\TestCase;

final class StacksTest extends TestCase
{
    public function testJuniper(): void
    {
        $member = fn (int $role, string $serial) => [
            'role' => $role, 'serialnumber' => $serial, 'macAddBase' => "\x02\0\0\0\0\x01", 'swVersion' => '20.4R3.8', 'priority' => 128, 'model' => 'ex4600-40f',
        ];
        $port = '11.' . implode('.', array_map(ord(...), str_split('vcp-255/1/0')));
        $device = Values::open(Values::device(
            Values::JUNIPER,
            [],
            Values::table(JnxVirtualChassisMemberEntry::class, [0 => $member(1, 'SERIAL1'), 1 => $member(2, 'SERIAL2'), 2 => $member(3, 'SERIAL3')]),
            Values::table(JnxVirtualChassisPortEntry::class, [
                "0.$port" => ['portAdminStatus' => 1, 'portOperStatus' => 1],
                "1.$port" => ['portAdminStatus' => 1, 'portOperStatus' => 2],
                "2.$port" => ['portAdminStatus' => 2, 'portOperStatus' => 2],
            ]),
        ));

        $stack = $device->stack;
        self::assertSame([StackRole::Primary, StackRole::Backup, StackRole::Member], array_column($stack->members ?? [], 'role'));
        $second = $stack?->members[1];
        self::assertSame(
            [1, 'ex4600-40f', 'SERIAL2', '02:00:00:00:00:01', '20.4R3.8', 128, null],
            [$second?->id, $second?->model, $second?->serialNumber, $second?->macAddress, $second?->osVersion, $second?->priority, $second?->isReady],
        );
        self::assertSame(['vcp-255/1/0', 1, false, true], [$stack?->ports[1]->name, $stack?->ports[1]->member, $stack?->ports[1]->isUp, $stack?->ports[1]->isEnabled]);
        self::assertSame(['Stack port vcp-255/1/0 of member 1: down'], array_map(strval(...), $device->problems()->all()), 'Not that which is shut down');
    }

    public function testCisco(): void
    {
        $device = Values::open(Values::device(
            Values::CISCO,
            [50 => 'StackPort1', 51 => 'StackPort2'],
            Values::table(CswSwitchInfoEntry::class, [
                2001 => ['numCurrent' => 2, 'role' => 2, 'state' => 6, 'swPriority' => 1, 'macAddress' => "\x02\0\0\0\0\x02"],
                1001 => ['numCurrent' => 1, 'role' => 1, 'state' => 4, 'swPriority' => 15],
            ]),
            Values::table(CswStackPortInfoEntry::class, [50 => ['operStatus' => 1], 51 => ['operStatus' => 2]]),
            Values::table(EntPhysicalEntry::class, [1001 => ['class' => 3, 'modelName' => 'WS-C3850', 'serialNum' => 'SERIAL1', 'softwareRev' => '16.12.5']]),
        ));

        $stack = $device->stack;
        self::assertSame([1, 2], array_keys($stack->members ?? []));
        $first = $stack?->members[1];
        self::assertSame(
            [StackRole::Primary, true, 'WS-C3850', 'SERIAL1', '16.12.5', 15],
            [$first?->role, $first?->isReady, $first?->model, $first?->serialNumber, $first?->osVersion, $first?->priority],
        );
        self::assertSame(['StackPort1' => true, 'StackPort2' => false], array_column($stack->ports ?? [], 'isUp', 'name'));
        // it does not say which ports should be up
        self::assertSame(['Stack member 2 is not ready: verMismatch'], array_map(strval(...), $device->problems()->all()));
    }

    public function testVpc(): void
    {
        $open = fn (int $keepAlive, int $peerLink, array $links) => Values::open(Values::device(
            Values::CISCO,
            [1 => 'Po1', 10 => 'Po10', 20 => 'Po20', 30 => 'Po30'],
            Values::table(IfEntry::class, [1 => ['operStatus' => $peerLink, 'adminStatus' => 1]]),
            Values::table(CVpcPeerKeepAliveEntry::class, [100 => ['status' => $keepAlive]]),
            Values::table(CVpcStatusPeerLinkEntry::class, [100 => ['ifIndex' => 1]]),
            Values::table(CVpcStatusHostLinkEntry::class, $links),
        ));

        $device = $open(2, 1, [
            '100.20' => ['ifIndex' => 20, 'status' => 2, 'consistencyStatus' => 1],
            '100.10' => ['ifIndex' => 10, 'status' => 3, 'consistencyStatus' => 1],
            '100.30' => ['ifIndex' => 30, 'status' => 1, 'consistencyStatus' => 3],
        ]);
        $mlag = $device->mlag;
        self::assertSame(['100', true, 'Po1', true, true], [$mlag?->domain, $mlag?->isPeerUp, $mlag?->peerLink?->name, $mlag?->isPeerLinkUp, $mlag?->isConsistent]);
        self::assertSame(
            [10 => ['Po10', true, null], 20 => ['Po20', false, true], 30 => ['Po30', false, false]],
            array_map(fn ($if) => [$if->interface?->name, $if->isUp, $if->isPeerUp], $mlag->interfaces ?? []),
        );
        self::assertSame(['Po20: down on this switch'], array_map(strval(...), $device->problems()->all()));

        self::assertSame([
            'MLAG: cannot reach the other switch',
            'MLAG: the link to the other switch is down',
            'MLAG: the config of the two switches does not agree',
        ], array_map(strval(...), $open(3, 2, ['100.10' => ['ifIndex' => 10, 'status' => 3, 'consistencyStatus' => 2]])->problems()->all()));

        $upgrading = $open(5, 1, [])->mlag;
        self::assertSame([null, null], [$upgrading?->isPeerUp, $upgrading?->isConsistent]);
        self::assertFalse($open(4, 1, [])->mlag?->isConsistent, 'The domains are not the same');
        self::assertNull(Values::open(Values::device(Values::CISCO, [], Values::table(CVpcPeerKeepAliveEntry::class, [0 => ['status' => 1]])))->mlag);
    }

    public function testASwitchOfItsOwnIsNotAStack(): void
    {
        self::assertNull(Values::open(Values::device(Values::JUNIPER, [], Values::table(JnxVirtualChassisMemberEntry::class, [0 => ['role' => 1]])))->stack);
        self::assertNull(Values::open(Values::device(Values::CISCO, [], Values::table(CswSwitchInfoEntry::class, [1001 => ['state' => 4]])))->stack);
    }
}
