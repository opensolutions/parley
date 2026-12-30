<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit\Device;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortEntry;
use OpenSolutions\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Snmp\Mib\IfMib\IfStackEntry;
use OpenSolutions\Snmp\Transport\ReplayTransport;
use OpenSolutions\Snmp\Value;
use OpenSolutions\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

final class LagTest extends TestCase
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
        self::assertSame([1, 2], array_keys($device->lags()[100]->members));
        self::assertSame(100, $device->lags()[100]->ifIndex);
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

    public function testADeviceWithoutLags(): void
    {
        self::assertSame([], new Client(new ReplayTransport([]))->lags());
    }

    /**
     * @return array<string, list<string>>
     */
    private static function names(Client $device): array
    {
        $names = [];
        foreach ($device->lags() as $lag) {
            $names[$lag->interface->name] = array_values(array_map(fn (IfEntry $if) => $if->name, $lag->members));
        }

        return $names;
    }

    /**
     * @param array<int, array{int, bool}> $lacp By port: what it is attached to and if it can be aggregated
     * @param list<array{0: int, 1: int, 2?: int}> $stack The higher and lower interfaces, and the status if not active
     */
    private static function device(array $lacp = [], array $stack = []): Client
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

        return new Client(new ReplayTransport($values));
    }
}
