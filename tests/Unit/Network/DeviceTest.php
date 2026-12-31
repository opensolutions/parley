<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit\Network;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Exception\NoSuchInterfaceException;
use OpenSolutions\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Snmp\Mib\Snmpv2Mib;
use OpenSolutions\Snmp\Network\Device;
use OpenSolutions\Snmp\Network\InterfaceKind;
use OpenSolutions\Snmp\Transport\ReplayTransport;
use OpenSolutions\Snmp\Value;
use OpenSolutions\Snmp\ValueType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DeviceTest extends TestCase
{
    private const string ROUTER = __DIR__ . '/../../fixtures/router01.txt';
    private const string EX4600 = __DIR__ . '/../../fixtures/devices/juniper-ex4600.txt';

    public function testSystemAndEngineAreOneRequestEach(): void
    {
        $transport = ReplayTransport::fromFile(self::ROUTER);
        $device = new Client($transport)->device();

        self::assertSame([], $transport->queries, 'Nothing until it is used');
        self::assertSame('router01', $device->name);
        self::assertSame('Test router, v1', $device->system->description);
        self::assertSame('1.3.6.1.4.1.8072.3.2.10', $device->system->objectId);
        self::assertSame(1234.56, $device->system->uptime?->seconds);
        self::assertSame('noc@example.com', $device->system->contact);
        self::assertSame('', $device->system->location);
        self::assertSame(6, $device->system->services);
        self::assertCount(1, $transport->queries);

        self::assertSame('80001f8880000aff01', (string) $device->engine->id);
        self::assertSame([12, 1234, null], [$device->engine->boots, $device->engine->time, $device->engine->maxMessageSize]);
        self::assertSame(
            '{"id":"80001f8880000aff01","boots":12,"time":1234,"maxMessageSize":null}',
            json_encode($device->engine, JSON_THROW_ON_ERROR),
        );
        self::assertCount(2, $transport->queries);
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
        self::assertNull($device->engine->id);
        self::assertSame([], $device->interfaces());
        self::assertSame([], $device->lags());
    }

    public function testInterfaces(): void
    {
        $device = Client::replay(self::ROUTER)->device();

        self::assertSame(
            [1 => 'lo', 2 => 'ge-0/0/1', 10 => 'a "quoted" name'],
            array_map(fn ($if) => $if->name, $device->interfaces()),
        );
        self::assertSame($device->interfaces()[2], $device->interface(2), 'The same object');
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
        self::assertSame('00:00:5e:00:53:01', (string) $if->macAddress);
        self::assertSame(PHP_INT_MAX, $if->inOctets, 'The 64 bit counter');
        self::assertCount(1, $transport->queries);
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

        $device->interfaces();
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
        self::assertSame(['et-0/0/26', 'et-0/0/27'], self::names($ae1->members));

        $port = $device->interface('et-0/0/26');
        self::assertTrue($port->isPhysical());
        self::assertFalse($port->isLag());
        self::assertSame($ae1, $port->lag);
        self::assertSame($port, $ae1->members[$port->ifIndex]);
        self::assertSame([], $port->members);
        self::assertNull($port->parent);
        self::assertSame(['et-0/0/26.0'], self::names($port->subinterfaces));

        $unit = $device->interface('ae1.0');
        self::assertSame(InterfaceKind::subinterface, $unit->kind);
        self::assertSame($ae1, $unit->parent);
        self::assertNull($unit->transceiver);
        self::assertFalse($unit->canHaveTransceiver);

        self::assertSame($ae1, $device->lags()[$ae1->ifIndex]);
    }

    public function testOnExtremeALagIsAlsoItsFirstMember(): void
    {
        $device = Client::replay(__DIR__ . '/../../fixtures/devices/extreme.txt')->device();
        $port = $device->interface('1:49');

        self::assertTrue($port->isPhysical());
        self::assertTrue($port->isLag());
        self::assertSame($port, $port->lag);
        self::assertSame($port, $device->interface('1:53')->lag);
        self::assertSame(['1:49', '1:53'], self::names($port->members));
    }

    /**
     * That is, looping over all interfaces costs no more than looking at one
     */
    public function testEverythingIsOnlyRequestedOnce(): void
    {
        $transport = ReplayTransport::fromFile(self::EX4600);
        $device = new Client($transport)->device();

        foreach ($device->interfaces() as $if) {
            [$if->kind, $if->lag, $if->members, $if->parent, $if->subinterfaces, $if->media?->type, $if->transceiver?->lanes];
        }

        self::assertSame([], array_filter(array_count_values($transport->queries), fn (int $times) => $times > 1));
        self::assertLessThan(60, count($transport->queries));
    }

    #[TestWith(['Gi0/1', 6, true, InterfaceKind::physical])]
    #[TestWith(['em0', 6, false, InterfaceKind::internal])]
    #[TestWith(['ge.1.1', 117, true, InterfaceKind::physical])]
    #[TestWith(['ae0', 161, false, InterfaceKind::lag])]
    #[TestWith(['Vl5', 53, false, InterfaceKind::vlan])]
    #[TestWith(['Vlan100', 136, false, InterfaceKind::vlan])]
    #[TestWith(['irb', 142, false, InterfaceKind::vlan])]
    #[TestWith(['Lo0', 24, false, InterfaceKind::loopback])]
    #[TestWith(['Tunnel1', 131, false, InterfaceKind::tunnel])]
    #[TestWith(['Vxlan1', 1, false, InterfaceKind::tunnel])]
    #[TestWith(['Nu0', 1, false, InterfaceKind::other])]
    #[TestWith(['vlink', 53, false, InterfaceKind::other])]
    public function testKinds(string $name, int $type, bool $connector, InterfaceKind $expected): void
    {
        $device = self::device([5 => ['name' => $name, 'type' => $type, 'connectorPresent' => $connector ? 1 : 2]]);

        self::assertSame($expected, $device->interface(5)->kind);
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

    /**
     * @param array<int, \OpenSolutions\Snmp\Network\NetworkInterface> $interfaces
     * @return list<string|null>
     */
    private static function names(array $interfaces): array
    {
        return array_values(array_map(fn ($if) => $if->name, $interfaces));
    }
}
