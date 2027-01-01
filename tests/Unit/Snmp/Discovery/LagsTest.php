<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Snmp\Discovery;

use Parley\Network\Device;
use Parley\Network\NetworkInterface;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\CiscoPagpMib\PagpEtherChannelEntry;
use Parley\Snmp\Mib\ExtremePortMib\ExtremePortLoadshare2Entry;
use Parley\Snmp\Mib\Ieee8023LagMib\Dot3adAggEntry;
use Parley\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortEntry;
use Parley\Snmp\Mib\IfMib\IfEntry;
use Parley\Snmp\Mib\IfMib\IfStackEntry;
use Parley\Snmp\Transport\ReplayTransport;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

final class LagsTest extends TestCase
{
    private const int LAG = 161;
    private const int ETHERNET = 6;
    private const int VLAN = 135;

    /** ifIndex => [name, type] */
    private const array INTERFACES = [
        1 => ['et1', self::ETHERNET],
        2 => ['et2', self::ETHERNET],
        3 => ['et3', self::ETHERNET],
        4 => ['et4', self::ETHERNET],
        100 => ['po1', self::LAG],
        101 => ['po2', self::LAG],
        200 => ['po1.10', self::VLAN],
    ];

    public function testLacp(): void
    {
        // et3 is individual, and et4 is configured but not attached
        $device = self::device(lacp: [1 => [100, true], 2 => [100, true], 3 => [101, false], 4 => [0, true]]);

        self::assertSame(['po1' => ['et1', 'et2'], 'po2' => []], self::names($device));
        self::assertSame([1, 2], array_keys($device->lags[100]->members->all()));
        self::assertSame(100, $device->lags[100]->ifIndex);
    }

    public function testAPortWhichIsItsOwnAggregatorIsNotALag(): void
    {
        self::assertSame(['po1' => [], 'po2' => []], self::names(self::device(lacp: [1 => [1, true]])));
    }

    public function testTheInterfaceStackIsUsedWithoutLacp(): void
    {
        // other things are also stacked, zero is the top or bottom, and et3 is not in service
        $device = self::device(stack: [[0, 200], [200, 100], [100, 2], [100, 1], [100, 3, 2], [1, 0], [2, 0], [101, 0]]);

        self::assertSame(['po1' => ['et1', 'et2'], 'po2' => []], self::names($device));
    }

    public function testLacpIsPreferredButTheInterfaceStackCanAddOtherLags(): void
    {
        // the stack has et2 in po1 but LACP says that it is not attached
        $device = self::device(
            lacp: [1 => [100, true], 2 => [0, true]],
            stack: [[100, 1], [100, 2], [101, 3]],
        );

        self::assertSame(['po1' => ['et1'], 'po2' => ['et3']], self::names($device));
    }

    /**
     * That is: enable sharing 49 grouping 49,53 / enable sharing 8 grouping 8
     */
    public function testExtremeUsesTheMasterPortForTheLag(): void
    {
        $integer = fn (int $value) => new Value(ValueType::Integer, $value);
        $status = ExtremePortLoadshare2Entry::COLUMNS['status'];
        $algorithm = ExtremePortLoadshare2Entry::COLUMNS['algorithm'];

        $values = ['1.3.6.1.2.1.1.2.0' => new Value(ValueType::ObjectIdentifier, '1.3.6.1.4.1.1916.2.206')];
        foreach ([1008, 1049, 1053] as $ifIndex) {
            $values[IfEntry::COLUMNS['index'] . ".$ifIndex"] = $integer($ifIndex);
            $values[IfEntry::COLUMNS['type'] . ".$ifIndex"] = $integer(self::ETHERNET);
        }
        foreach (['1049.1049' => 1, '1049.1053' => 1, '1049.1054' => 2, '1008.1008' => 1] as $index => $rowStatus) {
            $values["$algorithm.$index"] = $integer(7);
            $values["$status.$index"] = $integer($rowStatus);
        }
        $ports = fn (Device $device) => $device->lags->map(fn ($lag) => array_keys($lag->members->all()));

        self::assertSame([1008 => [1008], 1049 => [1049, 1053]], $ports(new Client(new ReplayTransport($values))->device()));

        // whether or not the master is also listed as a member of itself
        unset($values["$algorithm.1049.1049"], $values["$status.1049.1049"]);
        self::assertSame([1008 => [1008], 1049 => [1049, 1053]], $ports(new Client(new ReplayTransport($values))->device()));
    }

    /**
     * Cisco's own protocol, and static LAGs. The type of their LAGs is not that of a LAG.
     */
    public function testCiscoWithoutLacp(): void
    {
        $device = Values::open(Values::device(
            Values::CISCO,
            [10101 => 'Gi0/1', 10102 => 'Gi0/2', 10103 => 'Gi0/3', 10104 => 'Gi0/4', 5001 => 'Po1'],
            Values::table(PagpEtherChannelEntry::class, [
                10101 => ['ethcOperationMode' => 3, 'groupIfIndex' => 5001],
                10102 => ['ethcOperationMode' => 2, 'groupIfIndex' => 5001],
                10103 => ['ethcOperationMode' => 1, 'groupIfIndex' => 10103],
                10104 => ['ethcOperationMode' => 1, 'groupIfIndex' => 0],
            ]),
        ));

        self::assertSame(['Po1' => ['Gi0/1', 'Gi0/2']], self::names($device));
    }

    public function testUnattachedPorts(): void
    {
        $device = Values::open(Values::device(
            Values::OTHER,
            [1 => 'et1', 2 => 'et2', 3 => 'et3', 4 => 'et4', 5 => 'et5', 6 => 'et6', 100 => 'Po1', 101 => 'Po2', 102 => 'Po3', 103 => 'Po4'],
            Values::table(Dot3adAggEntry::class, [100 => ['actorAdminKey' => 10], 101 => ['actorAdminKey' => 20], 102 => ['actorAdminKey' => 30], 103 => ['actorAdminKey' => 30]]),
            Values::table(Dot3adAggPortEntry::class, [
                1 => ['attachedAggID' => 100, 'aggregateOrIndividual' => 1],
                2 => ['attachedAggID' => 0, 'aggregateOrIndividual' => 1, 'selectedAggID' => 101, 'actorAdminKey' => 10],
                5 => ['attachedAggID' => 0, 'aggregateOrIndividual' => 1, 'selectedAggID' => 0, 'actorAdminKey' => 20],
                6 => ['attachedAggID' => 0, 'aggregateOrIndividual' => 1, 'actorAdminKey' => 30], // two have this key
                3 => ['attachedAggID' => 0, 'aggregateOrIndividual' => 2], // not in a LAG
                4 => ['aggregateOrIndividual' => 1], // does not say
            ]),
        ));

        self::assertSame(['et2', 'et5', 'et6'], $device->unattachedLagPorts->pluck('name'));
        $lags = array_map(fn (string $name) => $device->interface($name)->configuredLag?->name, ['et1', 'et2', 'et3', 'et4', 'et5', 'et6']);
        self::assertSame(['Po1', 'Po2', null, null, 'Po2', null], $lags);
        self::assertNull($device->interface('et2')->lag);
    }

    public function testVendorTablesAreOnlyRequestedFromThatVendor(): void
    {
        $transport = new ReplayTransport(['1.3.6.1.2.1.1.2.0' => new Value(ValueType::ObjectIdentifier, '1.3.6.1.4.1.9.1.1')]);
        new Client($transport)->device()->lags;

        self::assertSame([], preg_grep('/1\.3\.6\.1\.4\.1\.1916/', $transport->queries));
    }

    public function testADeviceWithoutLags(): void
    {
        self::assertTrue(new Client(new ReplayTransport([]))->device()->lags->isEmpty());
    }

    /**
     * @return array<string, list<string>>
     */
    private static function names(Device $device): array
    {
        $names = [];
        foreach ($device->lags as $lag) {
            $names[$lag->name] = $lag->members->pluck('name');
        }

        return $names;
    }

    /**
     * @param array<int, array{int, bool}> $lacp By port: what it is attached to and if it can be aggregated
     * @param list<array{0: int, 1: int, 2?: int}> $stack The higher and lower interfaces, and the status if not active
     */
    private static function device(array $lacp = [], array $stack = []): Device
    {
        $integer = fn (int $value) => new Value(ValueType::Integer, $value);
        $values = [];

        foreach (self::INTERFACES as $ifIndex => [$name, $type]) {
            $values[IfEntry::COLUMNS['index'] . ".$ifIndex"] = $integer($ifIndex);
            $values[IfEntry::COLUMNS['type'] . ".$ifIndex"] = $integer($type);
            $values[IfEntry::COLUMNS['name'] . ".$ifIndex"] = new Value(ValueType::OctetString, $name);
        }

        foreach ($lacp as $port => [$lag, $canAggregate]) {
            $values[Dot3adAggPortEntry::COLUMNS['actorSystemPriority'] . ".$port"] = $integer(32768);
            $values[Dot3adAggPortEntry::COLUMNS['attachedAggID'] . ".$port"] = $integer($lag);
            $values[Dot3adAggPortEntry::COLUMNS['aggregateOrIndividual'] . ".$port"] = $integer($canAggregate ? 1 : 2);
        }

        foreach ($stack as $layers) {
            [$higher, $lower] = $layers;
            $values[IfStackEntry::COLUMNS['status'] . ".$higher.$lower"] = $integer($layers[2] ?? 1);
        }

        return new Client(new ReplayTransport($values))->device();
    }
}
