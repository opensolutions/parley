<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Network;

use Parley\Exception\NoSuchInterfaceException;
use Parley\Network\Device;
use Parley\Network\InterfaceKind;
use Parley\Network\NetworkInterface;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\ExtremePortMib\ExtremePortCongestionStatsEntry;
use Parley\Snmp\Mib\IfMib\IfEntry;
use Parley\Snmp\Mib\SnmpFrameworkMib;
use Parley\Snmp\Mib\Snmpv2Mib;
use Parley\Snmp\Transport\ReplayTransport;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DeviceTest extends TestCase
{
    private const string ROUTER = __DIR__ . '/../../fixtures/router01.txt';
    private const string EX4600 = __DIR__ . '/../../fixtures/devices/juniper-ex4600.txt';

    public function testSystemIsOneRequest(): void
    {
        $transport = ReplayTransport::fromFile(self::ROUTER);
        $device = new Client($transport)->device();

        self::assertSame([], $transport->queries, 'Nothing until it is used');
        self::assertSame('router01', $device->name);
        self::assertSame('Test router, v1', $device->system->description);
        self::assertSame(1234, $device->system->uptime);
        self::assertSame('noc@example.com', $device->system->contact);
        self::assertSame('', $device->system->location);
        self::assertCount(1, $transport->queries);
    }

    /**
     * sysUpTime is 32 bits of hundredths of a second, and so starts again from zero after 497 days
     *
     * @param int|null $engine In seconds
     */
    #[TestWith([1000, null, 1000])]
    #[TestWith([1000, 1005, 1000])]
    #[TestWith([1000, 42_950_673, 42_950_673])]
    #[TestWith([1000, 128_850_000, 128_850_000], 'three times')]
    #[TestWith([33_411_504, 119_303_942, 119_303_942], 'a real one, which has drifted by two hours')]
    #[TestWith([1000, 20_000_000, 1000], 'not the same thing')]
    public function testUptime(int $seconds, ?int $engine, int $expected): void
    {
        $values = [Snmpv2Mib::OBJECTS['sysUpTime'] . '.0' => new Value(ValueType::TimeTicks, $seconds * 100)];
        if ($engine !== null) {
            $values[SnmpFrameworkMib::OBJECTS['snmpEngineTime'] . '.0'] = new Value(ValueType::Integer, $engine);
        }

        self::assertSame($expected, new Client(new ReplayTransport($values))->device()->system->uptime);
    }

    public function testSystemIsMadeOfTheFirstObjectsInItsMib(): void
    {
        self::assertSame(
            ['sysDescr', 'sysObjectID', 'sysUpTime', 'sysContact', 'sysName', 'sysLocation', 'sysServices'],
            array_slice(array_keys(Snmpv2Mib::OBJECTS), 0, 7),
        );
    }

    public function testADeviceWithNothing(): void
    {
        $device = new Client(new ReplayTransport([]))->device();

        self::assertNull($device->name);
        self::assertNull($device->system->uptime);
        self::assertTrue($device->interfaces->isEmpty());
        self::assertTrue($device->lags->isEmpty());
    }

    public function testInterfaces(): void
    {
        $device = Client::replay(self::ROUTER)->device();

        self::assertSame(
            [1 => 'lo', 2 => 'ge-0/0/1', 10 => 'a "quoted" name'],
            $device->interfaces->map(fn ($if) => $if->name),
        );
        self::assertSame($device->interfaces[2], $device->interface(2), 'The same object');
        self::assertSame($device->interface(2), $device->interface('ge-0/0/1'));
        self::assertSame($device, $device->interface(2)->device);
    }

    public function testOneInterfaceOnlyRequestsThatInterface(): void
    {
        $transport = ReplayTransport::fromFile(self::ROUTER);
        $if = new Client($transport)->device()->interface(2);

        self::assertSame('ge-0/0/1', $if->name);
        self::assertSame(2, $if->ifIndex);
        self::assertSame(400000, $if->speed);
        self::assertSame('00:00:5e:00:53:01', $if->macAddress);
        self::assertSame(PHP_INT_MAX, $if->inOctets, 'The 64 bit counter');
        self::assertCount(1, $transport->queries);
    }

    /**
     * That is, relative to the uptime. TimeTicks are hundredths of a second and wrap at 2^32.
     */
    #[TestWith([100_000, 40_000, 600])]
    #[TestWith([100_000, 4_294_967_295, 1000])]
    #[TestWith([100_000, 4_294_867_296, 2000])]
    #[TestWith([100_000, 0, null], 'before the agent started')]
    #[TestWith([null, 40_000, null])]
    #[TestWith([100_000, null, null])]
    public function testLastChange(?int $uptime, ?int $lastChange, ?int $secondsAgo): void
    {
        $values = [IfEntry::COLUMNS['index'] . '.5' => new Value(ValueType::Integer, 5)];
        if ($uptime !== null) {
            $values['1.3.6.1.2.1.1.3.0'] = new Value(ValueType::TimeTicks, $uptime);
        }
        if ($lastChange !== null) {
            $values[IfEntry::COLUMNS['lastChange'] . '.5'] = new Value(ValueType::TimeTicks, $lastChange);
        }
        $actual = new Client(new ReplayTransport($values))->device()->interface(5)->lastChange;

        if ($secondsAgo === null) {
            self::assertNull($actual);
        } else {
            self::assertEqualsWithDelta(time() - $secondsAgo, $actual?->getTimestamp(), 2);
        }
    }

    public function testLastChangeIsInTheDefaultTimezone(): void
    {
        $original = date_default_timezone_get();
        date_default_timezone_set('Asia/Tokyo');

        try {
            $lastChange = new Client(new ReplayTransport([
                '1.3.6.1.2.1.1.3.0' => new Value(ValueType::TimeTicks, 100_000),
                IfEntry::COLUMNS['index'] . '.5' => new Value(ValueType::Integer, 5),
                IfEntry::COLUMNS['lastChange'] . '.5' => new Value(ValueType::TimeTicks, 40_000),
            ]))->device()->interface(5)->lastChange;

            self::assertSame('Asia/Tokyo', $lastChange?->getTimezone()->getName());
            self::assertEqualsWithDelta(time() - 600, $lastChange->getTimestamp(), 2);
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function testALagWithAMemberWhichDoesNotExist(): void
    {
        $device = new Device(new FakeSource(['ae1' => 1, 'et1' => 2], lags: [1 => [2, 99], 98 => [2]]));

        self::assertSame(['et1'], $device->interface('ae1')->members->pluck('name'));
        self::assertSame(['ae1'], $device->lags->pluck('name'));
    }

    #[TestWith([99])]
    #[TestWith(['ge-9/9/9'])]
    #[TestWith([''])]
    public function testAnInterfaceWhichDoesNotExist(int|string $interface): void
    {
        $device = Client::replay(self::ROUTER)->device();

        try {
            $device->interface($interface);
            self::fail('Expected an exception');
        } catch (NoSuchInterfaceException $e) {
            self::assertSame("There is no interface $interface", $e->getMessage());
        }

        self::assertNull($device->findInterface($interface));

        self::assertCount(3, $device->interfaces);
        self::assertNull($device->findInterface($interface));
        $this->expectException(NoSuchInterfaceException::class);
        $device->interface($interface);
    }

    public function testFallsBackTo32BitCountersAndSpeed(): void
    {
        $if = self::device([5 => ['name' => 'eth0', 'inOctets' => 123, 'speed' => 1_000_000_000]])->interface(5);

        self::assertSame(123, $if->inOctets);
        self::assertSame(1000, $if->speed);
        self::assertNull($if->outOctets);
    }

    public function testInterfacesAreLinked(): void
    {
        $device = Client::replay(self::EX4600)->device();

        $ae1 = $device->interface('ae1');
        self::assertTrue($ae1->isLag());
        self::assertFalse($ae1->isPhysical());
        self::assertNull($ae1->lag);
        self::assertSame(['et-0/0/26', 'et-0/0/27'], $ae1->members->pluck('name'));

        $port = $device->interface('et-0/0/26');
        self::assertTrue($port->isPhysical());
        self::assertFalse($port->isLag());
        self::assertSame($ae1, $port->lag);
        self::assertSame($port, $ae1->members[$port->ifIndex]);
        self::assertTrue($port->members->isEmpty());
        self::assertNull($port->parent);
        self::assertSame(['et-0/0/26.0'], $port->subinterfaces->pluck('name'));

        $unit = $device->interface('ae1.0');
        self::assertSame(InterfaceKind::Subinterface, $unit->kind);
        self::assertTrue($unit->isSubinterface());
        self::assertSame($ae1, $unit->parent);
        self::assertNull($unit->transceiver);
        self::assertFalse($unit->canHaveTransceiver);

        self::assertSame($ae1, $device->lags[$ae1->ifIndex]);
    }

    public function testOnExtremeALagIsAlsoItsFirstMember(): void
    {
        $device = Client::replay(__DIR__ . '/../../fixtures/devices/extreme.txt')->device();
        $port = $device->interface('1:49');

        self::assertTrue($port->isPhysical());
        self::assertTrue($port->isLag());
        self::assertSame($port, $port->lag);
        self::assertSame($port, $device->interface('1:53')->lag);
        self::assertSame(['1:49', '1:53'], $port->members->pluck('name'));

        self::assertSame(InterfaceKind::Physical, $port->kind);
        self::assertTrue($port->isKind(InterfaceKind::Lag));
        self::assertTrue($port->isKind(InterfaceKind::Physical));
        self::assertFalse($port->isKind(InterfaceKind::Vlan, InterfaceKind::Loopback));
        self::assertFalse($device->interface('1:53')->isKind(InterfaceKind::Lag));
    }

    /**
     * That is, looping over all interfaces costs no more than looking at one
     */
    #[TestWith(['arista-7280', 105])]
    #[TestWith(['cisco', 195])]
    #[TestWith(['extreme', 125])]
    #[TestWith(['juniper-ex4600', 150])]
    public function testEverythingIsOnlyRequestedOnce(string $recording, int $most): void
    {
        $transport = ReplayTransport::fromFile(__DIR__ . "/../../fixtures/devices/$recording.txt");
        $device = new Client($transport)->device();

        foreach ($device->interfaces as $if) {
            [$if->kind, $if->lag, $if->members, $if->parent, $if->subinterfaces, $if->media?->type, $if->transceiver?->lanes];
            [$if->outDiscards, $if->neighbours, $if->ipAddresses, $if->untaggedVlan, $if->taggedVlans];
        }
        for ($i = 0; $i < 2; $i++) {
            [$device->platform, $device->health, $device->vlans, $device->macTable, $device->arpTable, $device->spanningTree, $device->bgp];
            [$device->inventory, $device->ospf, $device->isis, $device->bfdSessions, $device->virtualRouters, $device->stack, $device->mlag, $device->routeCount];
        }

        self::assertSame([], array_filter(array_count_values(preg_grep('/^walk/', $transport->queries)), fn (int $times) => $times > 1));
        self::assertLessThan($most, count($transport->queries));
    }

    #[TestWith(['Gi0/1', 6, true, InterfaceKind::Physical])]
    #[TestWith(['em0', 6, false, InterfaceKind::Internal])]
    #[TestWith(['ge.1.1', 117, true, InterfaceKind::Physical])]
    #[TestWith(['ae0', 161, false, InterfaceKind::Lag])]
    #[TestWith(['Vl5', 53, false, InterfaceKind::Vlan])]
    #[TestWith(['Vlan100', 136, false, InterfaceKind::Vlan])]
    #[TestWith(['irb', 142, false, InterfaceKind::Vlan])]
    #[TestWith(['Lo0', 24, false, InterfaceKind::Loopback])]
    #[TestWith(['Tunnel1', 131, false, InterfaceKind::Tunnel])]
    #[TestWith(['Vxlan1', 1, false, InterfaceKind::Tunnel])]
    #[TestWith(['Nu0', 1, false, InterfaceKind::Other])]
    #[TestWith(['vlink', 53, false, InterfaceKind::Other])]
    public function testKinds(string $name, int $type, bool $connector, InterfaceKind $expected): void
    {
        $device = self::device([5 => ['name' => $name, 'type' => $type, 'connectorPresent' => $connector ? 1 : 2]]);

        $if = $device->interface(5);
        self::assertSame($expected, $if->kind);
        self::assertSame($type, $if->type);
        self::assertSame([
            $expected === InterfaceKind::Physical,
            $expected === InterfaceKind::Vlan,
            $expected === InterfaceKind::Loopback,
            $expected === InterfaceKind::Tunnel,
            false,
        ], [$if->isPhysical(), $if->isVlan(), $if->isLoopback(), $if->isTunnel(), $if->isSubinterface()]);
    }

    public function testTypes(): void
    {
        $device = self::device([5 => ['type' => 99999], 6 => ['name' => 'eth0']]);

        self::assertSame(99999, $device->interface(5)->type, 'Newer than our copy of the MIB');
        self::assertNull($device->interface(6)->type);
    }

    /**
     * Extreme's ifOutDiscards does not have those dropped due to congestion, and so we use their own counter. Not all of their
     * interfaces have that.
     */
    #[TestWith(['1916.2.195', [5 => 1234, 6 => 0, 7 => 3]])]
    #[TestWith(['9.1.1227', [5 => 1, 6 => 2, 7 => 3]])]
    public function testPacketsDroppedDueToCongestion(string $objectId, array $expected): void
    {
        $values = ['1.3.6.1.2.1.1.2.0' => new Value(ValueType::ObjectIdentifier, "1.3.6.1.4.1.$objectId")];
        foreach ([5 => 1, 6 => 2, 7 => 3] as $ifIndex => $discards) {
            $values[IfEntry::COLUMNS['index'] . ".$ifIndex"] = new Value(ValueType::Integer, $ifIndex);
            $values[IfEntry::COLUMNS['outDiscards'] . ".$ifIndex"] = new Value(ValueType::Unsigned, $discards);
        }
        foreach ([5 => 1234, 6 => 0] as $ifIndex => $dropped) {
            $values[ExtremePortCongestionStatsEntry::COLUMNS['pkts'] . ".$ifIndex"] = new Value(ValueType::Counter64, $dropped);
        }
        $transport = new ReplayTransport($values);
        $device = new Client($transport)->device();

        self::assertSame($expected, $device->interfaces->map(fn (NetworkInterface $if) => $if->outDiscards));
        self::assertSame($expected[5], new Client($transport)->device()->interface(5)->outDiscards);
        self::assertCount(
            $objectId === '1916.2.195' ? 2 : 0,
            preg_grep('/1\.3\.6\.1\.4\.1\.1916\.1\.4\.14/', $transport->queries),
            'Once for each device, and only for Extreme',
        );
    }

    #[TestWith([1, 1, true, true])]
    #[TestWith([1, 2, true, false])]
    #[TestWith([2, 2, false, false])]
    #[TestWith([1, 7, true, false])]
    #[TestWith([null, null, false, false])]
    public function testUpAndEnabled(?int $admin, ?int $oper, bool $enabled, bool $up): void
    {
        $if = self::device([5 => array_filter(['name' => 'eth0', 'adminStatus' => $admin, 'operStatus' => $oper])])->interface(5);

        self::assertSame([$enabled, $up], [$if->isEnabled(), $if->isUp()]);
    }

    /**
     * @param array<int, array<string, int|string>> $interfaces Columns by ifIndex
     */
    private static function device(array $interfaces): Device
    {
        $values = [];
        foreach ($interfaces as $ifIndex => $columns) {
            foreach (['index' => $ifIndex] + $columns as $column => $value) {
                $type = is_int($value) ? ValueType::Integer : ValueType::OctetString;
                $values[IfEntry::COLUMNS[$column] . ".$ifIndex"] = new Value($type, $value);
            }
        }

        return new Client(new ReplayTransport($values))->device();
    }
}
