<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Network\StpInstance;
use OpenSolutions\Parley\Network\StpPort;
use OpenSolutions\Parley\Network\StpProtocol;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\BridgeMib;
use OpenSolutions\Parley\Snmp\Mib\BridgeMib\Dot1dBasePortEntry;
use OpenSolutions\Parley\Snmp\Mib\BridgeMib\Dot1dStpPortEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoStpExtensionsMib;
use OpenSolutions\Parley\Snmp\Mib\CiscoStpExtensionsMib\StpxRSTPPortRoleEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoStpExtensionsMib\StpxSMSTInstanceEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VtpVlanEntry;
use OpenSolutions\Parley\Snmp\Mib\RstpMib;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

final class SpanningTreeTest extends TestCase
{
    private const array PORTS = [501 => 'et1', 502 => 'et2', 503 => 'et3', 504 => 'et4', 505 => 'et5'];
    private const string BRIDGE = "\x02\0\0\0\0\x01";
    private const string ROOT = "\x02\0\0\0\0\x09";

    public function testStandard(): void
    {
        $tree = Values::open(self::values(Values::OTHER))->spanningTree;

        self::assertSame(StpProtocol::Rstp, $tree?->protocol);
        self::assertSame(['02:00:00:00:00:01', 32768], [$tree->bridge, $tree->priority]);
        self::assertSame(['02:00:00:00:00:09', 4096, 2000], [$tree->root, $tree->rootPriority, $tree->rootCost]);
        self::assertSame('et1', $tree->rootPort?->name);
        self::assertFalse($tree->isRoot());
        self::assertSame([5, 600], [$tree->topologyChanges, $tree->lastTopologyChange]);
        self::assertSame([0], array_keys($tree->instances));
        self::assertNull($tree->instances[0]->vlans);
        self::assertSame([
            'et1' => 'root forwarding 2000',
            'et2' => 'designated forwarding 2000',
            'et3' => 'alternate blocking 2000',
            'et4' => 'backUp blocking 2000',
            'et5' => 'disabled disabled 2000',
        ], self::ports($tree->instances[0]));
    }

    public function testTheRootAsText(): void
    {
        foreach (['4096/02:00:00:00:00:09', '1000020000000009'] as $root) {
            $tree = Values::open(array_merge(self::values(Values::OTHER), Values::objects(BridgeMib::OBJECTS, ['dot1dStpDesignatedRoot' => $root])))->spanningTree;
            self::assertSame(['02:00:00:00:00:09', 4096], [$tree?->root, $tree?->rootPriority]);
        }
    }

    public function testTheRoot(): void
    {
        $tree = Values::open(array_merge(self::values(Values::OTHER), Values::objects(BridgeMib::OBJECTS, [
            'dot1dStpDesignatedRoot' => "\x80\0" . self::BRIDGE,
            'dot1dStpRootPort' => 0,
        ])))->spanningTree;

        self::assertTrue($tree?->isRoot());
        self::assertNull($tree->rootPort);
    }

    public function testNone(): void
    {
        self::assertNull(Values::open(Values::device(Values::OTHER))->spanningTree);

        // Extreme say that they are the root even if it is not on
        self::assertNull(Values::open(Values::device(Values::EXTREME, [], Values::objects(BridgeMib::OBJECTS, [
            'dot1dBaseBridgeAddress' => self::BRIDGE,
            'dot1dStpDesignatedRoot' => "\x80\0" . self::BRIDGE,
        ])))->spanningTree);
    }

    /**
     * With one for each VLAN, and ports which are not in VLAN 1
     */
    public function testCiscoRapidPvst(): void
    {
        $values = self::values(
            Values::CISCO,
            Values::objects(CiscoStpExtensionsMib::OBJECTS, ['stpxSpanningTreeType' => 5]),
            Values::table(StpxRSTPPortRoleEntry::class, ['1.1' => ['value' => 2], '1.3' => ['value' => 4], '10.1' => ['value' => 3], '10.6' => ['value' => 2]]),
        );
        $vlan10 = [
            ...Values::objects(BridgeMib::OBJECTS, ['dot1dStpDesignatedRoot' => "\x10\x0A" . self::ROOT, 'dot1dStpRootPort' => 6, 'dot1dStpRootCost' => 4]),
            ...Values::table(Dot1dBasePortEntry::class, [6 => ['portIfIndex' => 505]]),
            ...Values::table(Dot1dStpPortEntry::class, [6 => ['portState' => 5, 'portPathCost' => 4]]),
        ];
        $tree = new Client(new ReplayTransport($values, [10 => $vlan10]))->device()->spanningTree;

        self::assertSame(StpProtocol::RapidPvst, $tree?->protocol);
        self::assertSame([[1], [10]], array_values(array_map(fn (StpInstance $i) => $i->vlans, $tree->instances)));
        self::assertSame(['et1' => 'root forwarding 2000', 'et3' => 'alternate blocking 2000'], self::ports($tree->instances[1], ['et1', 'et3']));
        self::assertSame(['et5' => 'root forwarding 4'], self::ports($tree->instances[10]));

        // each has its own root
        $of = $tree->instances[10];
        self::assertSame([false, '02:00:00:00:00:09', 4106, 4, 'et5'], [$of->isRoot, $of->root, $of->rootPriority, $of->rootCost, $of->rootPort?->name]);
        self::assertSame('et1', $tree->instances[1]->rootPort?->name);
    }

    /**
     * Without rapid spanning tree there is nothing with the roles, and so they are from BRIDGE-MIB
     */
    public function testCiscoPvst(): void
    {
        $values = self::values(
            Values::CISCO,
            Values::objects(CiscoStpExtensionsMib::OBJECTS, ['stpxSpanningTreeType' => 1]),
            Values::table(VtpVlanEntry::class, ['1.1' => ['type' => 1, 'state' => 1], '1.10' => ['type' => 1, 'state' => 1], '1.1002' => ['type' => 2, 'state' => 1]]),
        );
        $vlan10 = [
            ...Values::objects(BridgeMib::OBJECTS, ['dot1dStpDesignatedRoot' => "\x80\x0A" . self::BRIDGE, 'dot1dStpRootPort' => 0]),
            ...Values::table(Dot1dBasePortEntry::class, [6 => ['portIfIndex' => 505]]),
            ...Values::table(Dot1dStpPortEntry::class, [6 => ['portState' => 5, 'portPathCost' => 4]]),
        ];
        $tree = new Client(new ReplayTransport($values, [10 => $vlan10]))->device()->spanningTree;

        self::assertSame(StpProtocol::Pvst, $tree?->protocol);
        self::assertSame([1, 10], array_keys($tree->instances));
        self::assertSame([false, true], array_values(array_map(fn (StpInstance $i) => $i->isRoot, $tree->instances)));
        self::assertSame(['et5' => 'designated forwarding 4'], self::ports($tree->instances[10]));
    }

    public function testCiscoMstp(): void
    {
        $tree = Values::open(self::values(
            Values::CISCO,
            Values::objects(CiscoStpExtensionsMib::OBJECTS, ['stpxSpanningTreeType' => 4]),
            Values::table(StpxRSTPPortRoleEntry::class, ['0.1' => ['value' => 2], '1.1' => ['value' => 7]]),
            Values::table(StpxSMSTInstanceEntry::class, [
                1 => ['vlansMapped1k2k' => Values::bits(256, 0, 10, 20), 'vlansMapped3k4k' => Values::bits(256, 2048, 3000)],
            ]),
        ))->spanningTree;

        self::assertSame(StpProtocol::Mstp, $tree?->protocol);
        self::assertSame([null, [10, 20, 3000]], array_map(fn (StpInstance $i) => $i->vlans, $tree->instances));
        self::assertSame(['et1' => 'root forwarding 2000'], self::ports($tree->instances[0], ['et1']));
        self::assertSame(['et1' => 'master  '], self::ports($tree->instances[1]));
    }

    /** @return array<string, Value> */
    private static function values(string $vendor, array ...$more): array
    {
        $port = fn (int $state, string $designated = self::ROOT) => ['portState' => $state, 'portPathCost' => 2000, 'portDesignatedBridge' => "\x80\0$designated"];

        return Values::device(
            $vendor,
            self::PORTS,
            Values::objects(BridgeMib::OBJECTS, [
                'dot1dBaseBridgeAddress' => self::BRIDGE,
                'dot1dStpPriority' => 32768,
                'dot1dStpTimeSinceTopologyChange' => new Value(ValueType::TimeTicks, 60000),
                'dot1dStpTopChanges' => 5,
                'dot1dStpDesignatedRoot' => "\x10\0" . self::ROOT,
                'dot1dStpRootCost' => 2000,
                'dot1dStpRootPort' => 1,
            ]),
            Values::objects(RstpMib::OBJECTS, ['dot1dStpVersion' => 2]),
            Values::table(Dot1dBasePortEntry::class, array_combine(range(1, 5), array_map(fn (int $i) => ['portIfIndex' => $i], array_keys(self::PORTS)))),
            Values::table(Dot1dStpPortEntry::class, [
                1 => $port(5),
                2 => $port(5, self::BRIDGE),
                3 => $port(2),
                4 => $port(2, self::BRIDGE),
                5 => $port(1),
            ]),
            ...$more,
        );
    }

    /**
     * @param list<string>|null $only
     * @return array<string, string>
     */
    private static function ports(StpInstance $instance, ?array $only = null): array
    {
        $ports = [];
        foreach ($instance->ports as $ifIndex => $port) {
            self::assertSame($ifIndex, $port->interface->ifIndex);
            if ($only !== null && !in_array($port->interface->name, $only, true)) {
                continue;
            }
            $ports[(string) $port->interface->name] = self::describe($port);
        }

        return $ports;
    }

    private static function describe(StpPort $port): string
    {
        return "{$port->role?->value} {$port->state?->value} $port->cost";
    }
}
