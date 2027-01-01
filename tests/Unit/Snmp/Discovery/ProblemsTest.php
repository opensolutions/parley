<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Snmp\Discovery;

use Parley\Network\Device;
use Parley\Network\Duplex;
use Parley\Network\HardwareTable;
use Parley\Network\Problem;
use Parley\Network\ProblemKind;
use Parley\Network\Queue;
use Parley\Network\Severity;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\AristaConfigManMib;
use Parley\Snmp\Mib\AristaConfigManMib\AristaCmdHistoryEventEntry;
use Parley\Snmp\Mib\AristaHardwareUtilizationMib\AristaHardwareUtilizationEntry;
use Parley\Snmp\Mib\AristaIfMib\AristaIfEntry;
use Parley\Snmp\Mib\AristaQueueMib\AristaEgressQueueEntry;
use Parley\Snmp\Mib\Bgp4Mib\BgpPeerEntry;
use Parley\Snmp\Mib\CiscoConfigManMib;
use Parley\Snmp\Mib\CiscoErrDisableMib\CErrDisableIfStatusEntry;
use Parley\Snmp\Mib\EtherLikeMib\Dot3HCStatsEntry;
use Parley\Snmp\Mib\EtherLikeMib\Dot3StatsEntry;
use Parley\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortEntry;
use Parley\Snmp\Mib\IfMib\IfEntry;
use Parley\Snmp\Mib\JuniperAlarmMib;
use Parley\Snmp\Mib\JuniperCfgmgmtMib;
use Parley\Snmp\Mib\JuniperCosMib\JnxCosFcEntry;
use Parley\Snmp\Mib\JuniperCosMib\JnxCosQstatEntry;
use Parley\Snmp\Mib\Snmpv2Mib;
use Parley\Snmp\Transport\ReplayTransport;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What is there for monitoring: errors, LACP, alarms, changes to the config, and the list of everything that is wrong
 */
final class ProblemsTest extends TestCase
{
    private const string PARTNER = "\x02\0\0\0\0\x01";

    /** The bits for: active, fast, aggregation, synchronised, collecting, distributing, defaulted, expired */
    private const string WORKING = "\xFC";
    private const string SLOW = "\xBC";
    private const string NO_ANSWER = "\xE2";

    public function testNothingIsWrong(): void
    {
        self::assertCount(0, self::open(Values::ARISTA, [1 => 'et1'], up: [1])->problems());
    }

    public function testOnlySomeKinds(): void
    {
        $transport = ReplayTransport::fromFile(__DIR__ . '/../../../fixtures/devices/juniper-ex4600.txt');
        $device = new Client($transport)->device();

        self::assertSame(['The disk / is 90.3% full'], array_map(strval(...), $device->problems(ProblemKind::Disk)->all()));
        $asked = count($transport->queries);
        self::assertSame(
            ['The device has a warning alarm', 'The disk / is 90.3% full'],
            array_map(strval(...), $device->problems(ProblemKind::Disk, ProblemKind::Alarm, ProblemKind::Temperature)->all()),
        );
        self::assertCount($asked, $transport->queries, 'These are all from the same place');
        self::assertSame(['xe-0/0/23: light received is -0.59 dBm'], array_map(strval(...), $device->problems(ProblemKind::Transceiver)->all()));
        self::assertSame([], preg_grep('/1\.3\.6\.1\.2\.1\.(14|15|68|138|191|207|222)\./', $transport->queries), 'Nothing about routing');
    }

    public function testPortsDisabledByTheDevice(): void
    {
        $arista = self::open(Values::ARISTA, [1 => 'et1', 2 => 'et2'], Values::table(AristaIfEntry::class, [
            1 => ['errDisabledReason' => 'bpduguard', 'operStatusChanges' => 5],
            2 => ['errDisabledReason' => '', 'operStatusChanges' => 1],
        ]));
        self::assertSame(['et1: disabled due to bpduguard'], self::describe($arista));
        self::assertSame($arista->interfaces[1], $arista->problems()[0]->interface);
        self::assertSame([5, 1], $arista->interfaces->pluck('statusChanges'));

        // the second is just VLAN 20 of the port
        $cisco = self::open(Values::CISCO, [1 => 'Gi1', 2 => 'Gi2'], Values::table(CErrDisableIfStatusEntry::class, [
            '1.0' => ['cause' => 14],
            '2.20' => ['cause' => 2],
        ]));
        self::assertSame(['Gi1: disabled due to stormControl'], self::describe($cisco));
        self::assertNull($cisco->interfaces[2]?->errorDisabledReason);
    }

    public function testErrorsAndDuplex(): void
    {
        $device = self::open(Values::JUNIPER, [1 => 'ge-0/0/1', 2 => 'ge-0/0/2', 3 => 'ge-0/0/1.0', 4 => 'ge-0/0/3'], Values::table(Dot3StatsEntry::class, [
            1 => ['fcsErrors' => 5, 'frameTooLongs' => 6, 'duplexStatus' => 3],
            2 => ['fcsErrors' => 5, 'duplexStatus' => 2],
            3 => ['fcsErrors' => 5, 'duplexStatus' => 2],
            4 => ['duplexStatus' => 1],
        ]), Values::table(Dot3HCStatsEntry::class, [2 => ['fcsErrors' => 5_000_000_000]]), up: [1, 2, 3, 4]);

        self::assertSame([5, 6, null], [$device->interfaces[1]?->errorDetail?->fcs, $device->interfaces[1]?->errorDetail?->tooLong, $device->interfaces[1]?->errorDetail?->symbol]);
        self::assertSame(5_000_000_000, $device->interfaces[2]?->errorDetail?->fcs, '64 bits if it has them');
        self::assertNull($device->interfaces[3]?->errorDetail, 'Junos repeats those of the port');
        self::assertNull($device->interfaces[4]?->errorDetail);
        self::assertSame([Duplex::Full, Duplex::Half, null, null], $device->interfaces->pluck('duplex'));
        self::assertSame(['ge-0/0/2: half duplex'], self::describe($device));
    }

    public function testLacp(): void
    {
        $port = fn (int $attached, string $ours, string $theirs = '', string $partner = self::PARTNER) => [
            'attachedAggID' => $attached,
            'aggregateOrIndividual' => 1,
            'actorOperState' => $ours,
            'partnerOperState' => $theirs,
            'partnerOperSystemID' => $partner,
            'partnerOperKey' => 7,
        ];
        $names = [1 => 'et1', 2 => 'et2', 3 => 'et3', 4 => 'et4', 5 => 'et5', 6 => 'et6', 100 => 'po1'];
        $device = self::open(Values::ARISTA, $names, Values::table(Dot3adAggPortEntry::class, [
            1 => $port(100, self::WORKING, self::SLOW),
            2 => $port(100, self::NO_ANSWER, "\0", "\0\0\0\0\0\0"),
            3 => $port(100, self::WORKING, self::WORKING),
            4 => $port(0, self::NO_ANSWER, "\0", "\0\0\0\0\0\0"),
            5 => $port(100, "\0", "\0", "\0\0\0\0\0\0"),
        ]), up: [1, 2, 4, 5, 6, 100]);

        $lacp = $device->interfaces[1]?->lacp;
        self::assertTrue($lacp?->isWorking());
        self::assertSame(['02:00:00:00:00:01', 7], [$lacp->partner, $lacp->partnerKey]);
        self::assertSame([true, false], [$lacp->ours->isFast, $lacp->theirs->isFast]);

        $lacp = $device->interfaces[2]?->lacp;
        self::assertFalse($lacp?->isWorking());
        self::assertSame([null, null, true], [$lacp->partner, $lacp->partnerKey, $lacp->ours->isDefaulted]);
        self::assertNull($device->interfaces[5]?->lacp, 'A static LAG');
        self::assertNull($device->interfaces[6]?->lacp, 'Not in a LAG');

        self::assertSame([
            'et4: should be in a LAG but is not',
            'et2: LACP is not working, and it is part of po1',
            'et3: down, and is part of po1',
        ], self::describe($device));
    }

    public function testAlarms(): void
    {
        $alarms = fn (int $yellow, int $red) => Values::objects(JuniperAlarmMib::OBJECTS, [
            'jnxYellowAlarmState' => $yellow,
            'jnxYellowAlarmCount' => 2,
            'jnxYellowAlarmLastChange' => self::ticks(100),
            'jnxRedAlarmState' => $red,
        ]);

        $device = self::open(Values::JUNIPER, [], $alarms(3, 3));
        self::assertSame(['The device has a critical alarm', 'The device has a warning alarm'], self::describe($device));
        $alarm = $device->health->alarms[1];
        self::assertSame(2, $alarm->count);
        self::assertEqualsWithDelta(time() - 900, $alarm->since?->getTimestamp(), 2);

        self::assertSame([], self::open(Values::JUNIPER, [], $alarms(2, 1))->health->alarms);
    }

    public function testHardwareTables(): void
    {
        $index = fn (string ...$names) => implode('.', array_map(
            fn (string $name) => rtrim(strlen($name) . '.' . implode('.', array_map(ord(...), $name === '' ? [] : str_split($name))), '.'),
            $names,
        ));
        $device = self::open(Values::ARISTA, [], Values::table(AristaHardwareUtilizationEntry::class, [
            $index('LEM', '', '') => ['inUseEntries' => 74, 'freeEntries' => 26, 'highWatermark' => 90],
            $index('TCAM', 'ACL', 'Fap0.1') => ['inUseEntries' => 80, 'freeEntries' => 20],
            $index('FEC', 'Routing', '') => ['inUseEntries' => 1000, 'freeEntries' => 0],
            // the maximum is not what is used and free, as other features use it too
            $index('Routing', 'V6Hosts', '') => ['inUseEntries' => 0, 'freeEntries' => 10, 'maxEntries' => 1000],
            $index('None', '', '') => ['inUseEntries' => 0, 'freeEntries' => 0],
        ]));

        self::assertEquals(new HardwareTable('LEM', null, null, 74, 26, 90), $device->health->tables[0]);
        self::assertSame([74.0, 80.0, 100.0, 0.0], array_column($device->health->tables, 'percentUsed'));
        self::assertSame(
            ['The hardware table TCAM ACL Fap0.1 is 80% full', 'The hardware table FEC Routing is 100% full'],
            self::describe($device),
        );
        self::assertSame([Severity::Warning, Severity::Critical], $device->problems()->pluck('severity'));
    }

    public function testQueues(): void
    {
        $arista = self::open(Values::ARISTA, [1 => 'et1', 2 => 'et2'], Values::table(AristaEgressQueueEntry::class, [
            '1.0.0' => ['queuePkts' => 10, 'queueBytes' => 1000, 'queuePktsDropped' => 3, 'queueBytesDropped' => 300],
            '1.8.1' => ['queuePkts' => 1],
        ]));
        self::assertEquals([new Queue(0, 'unicast', 10, 1000, 3, 300), new Queue(8, 'multicast', 1)], $arista->interfaces[1]?->queues);
        self::assertSame([], $arista->interfaces[2]?->queues);

        // two classes use the first queue, and the second is not in the config
        $juniper = self::open(Values::JUNIPER, [1 => 'ge-0/0/1'], Values::table(JnxCosQstatEntry::class, [
            '1.0' => ['txedPkts' => 10, 'txedBytes' => 1000, 'totalDropPkts' => 3, 'totalDropBytes' => 300],
            '1.5' => ['txedPkts' => 0],
        ]), Values::table(JnxCosFcEntry::class, ['1.97' => ['fcQueueNr' => 0], '1.98' => ['fcQueueNr' => 0]]));
        self::assertEquals([new Queue(0, 'a, b', 10, 1000, 3, 300), new Queue(5, null, 0)], $juniper->interfaces[1]?->queues);

        self::assertSame([], self::open(Values::OTHER, [1 => 'eth1'])->interfaces[1]?->queues);
    }

    /**
     * Whether there is a save of the running config after the last change
     */
    public function testAristaConfigChanges(): void
    {
        $change = fn (int $saved, int $destination = 4) => self::open(
            Values::ARISTA,
            [],
            Values::objects(AristaConfigManMib::OBJECTS, ['aristaCmdHistoryRunningLastChanged' => self::ticks(500)]),
            Values::table(AristaCmdHistoryEventEntry::class, [
                1 => ['time' => self::ticks(400), 'configSource' => 2, 'configDestination' => 3],
                2 => ['time' => self::ticks($saved), 'configSource' => 3, 'configDestination' => $destination],
            ]),
        )->lastConfigChange;

        self::assertEqualsWithDelta(time() - 500, $change(600)?->time?->getTimestamp(), 2);
        self::assertTrue($change(600)->isSaved);
        self::assertNull($change(450)?->isSaved, 'The list can be missing the latest');
        self::assertNull($change(600, 5)?->isSaved, 'A copy to somewhere else');
        self::assertNull(self::open(Values::ARISTA)->lastConfigChange);
    }

    public function testBgp(): void
    {
        $peer = fn (int $state, int $admin) => ['state' => $state, 'adminStatus' => $admin, 'remoteAs' => 64501];

        self::assertSame(['BGP session with 192.0.2.2 (AS64501): active'], self::describe(self::open(Values::OTHER, [], Values::table(BgpPeerEntry::class, [
            '192.0.2.1' => $peer(6, 2),
            '192.0.2.2' => $peer(3, 2),
            '192.0.2.3' => $peer(1, 1),
        ]))));
    }

    public function testConfigChanges(): void
    {
        $change = self::open(Values::JUNIPER, [], Values::objects(JuniperCfgmgmtMib::OBJECTS, [
            'jnxCmCfgChgLatestTime' => self::ticks(400),
            'jnxCmCfgChgLatestUser' => 'user1',
        ]))->lastConfigChange;
        self::assertEqualsWithDelta(time() - 600, $change?->time?->getTimestamp(), 2);
        self::assertSame(['user1', true], [$change->user, $change->isSaved]);

        self::assertNull(self::open(Values::JUNIPER)->lastConfigChange);
        self::assertNull(self::open(Values::CISCO)->lastConfigChange);
        self::assertNull(self::open(Values::OTHER)->lastConfigChange);
    }

    #[TestWith([500, 600, true])]
    #[TestWith([600, 500, false])]
    #[TestWith([600, 0, false], 'Never saved')]
    #[TestWith([20, 0, true], 'Loading it when it starts is also a change')]
    #[TestWith([600, null, null])]
    public function testWhetherACiscoHasSavedItsConfig(int $changed, ?int $saved, ?bool $expected): void
    {
        $change = self::open(Values::CISCO, [], Values::objects(CiscoConfigManMib::OBJECTS, array_filter([
            'ccmHistoryRunningLastChanged' => self::ticks($changed),
            'ccmHistoryRunningLastSaved' => $saved === null ? null : self::ticks($saved),
        ])))->lastConfigChange;

        self::assertEqualsWithDelta(time() - 1000 + $changed, $change?->time?->getTimestamp(), 2);
        self::assertSame($expected, $change->isSaved);
    }

    public function testCounters(): void
    {
        $open = fn () => self::open(Values::OTHER, [1 => 'eth1', 2 => 'eth2'], Values::table(IfEntry::class, [
            1 => ['hcInOctets' => 100, 'inOctets' => 1, 'highSpeed' => 1000, 'counterDiscontinuityTime' => self::ticks(5)],
            2 => ['inOctets' => 1],
        ]));
        $device = $open();

        $one = $device->interface('eth1')->counters;
        self::assertSame([100, true, 1000, 500], [$one->inOctets, $one->is64Bit, $one->speed, $one->resets]);
        self::assertEqualsWithDelta(microtime(true) - 1000, $one->startedAt, 2);
        self::assertFalse($device->interface('eth2')->counters->is64Bit);

        // the values of all interfaces are requested together, and so that is the time of each of them
        $device = $open();
        $before = microtime(true);
        self::assertSame(100, $device->interfaces[1]?->inOctets);
        $after = microtime(true);
        usleep(2000);
        self::assertLessThanOrEqual($after, $device->interfaces[2]?->counters->time);
        self::assertGreaterThanOrEqual($before, $device->interfaces[2]->counters->time);
    }

    /** @return list<string> */
    private static function describe(Device $device): array
    {
        return array_map(fn (Problem $problem) => (string) $problem, $device->problems()->all());
    }

    private static function ticks(int $seconds): Value
    {
        return new Value(ValueType::TimeTicks, $seconds * 100);
    }

    /**
     * Up for 1000 seconds
     *
     * @param array<int, string> $interfaces
     * @param array<string, Value> $values
     * @param array<string, Value> $more
     * @param list<int> $up
     */
    private static function open(string $objectId, array $interfaces = [], array $values = [], array $more = [], array $up = []): Device
    {
        $states = [];
        foreach (array_keys($interfaces) as $ifIndex) {
            $states[$ifIndex] = ['adminStatus' => 1, 'operStatus' => in_array($ifIndex, $up, true) ? 1 : 2];
        }

        return Values::open(Values::device(
            $objectId,
            $interfaces,
            Values::objects(Snmpv2Mib::OBJECTS, ['sysUpTime' => self::ticks(1000)]),
            Values::table(IfEntry::class, $states),
            $values,
            $more,
        ));
    }
}
