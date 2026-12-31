<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Network\HardwarePart;
use OpenSolutions\Parley\Network\Health;
use OpenSolutions\Parley\Network\Memory;
use OpenSolutions\Parley\Network\Processor;
use OpenSolutions\Parley\Network\Temperature;
use OpenSolutions\Parley\Snmp\Mib\CiscoEnhancedMempoolMib\CempMemPoolEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoEntityFruControlMib\CefcFanTrayStatusEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoEntityFruControlMib\CefcFRUPowerStatusEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoEnvmonMib\CiscoEnvMonFanStatusEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoEnvmonMib\CiscoEnvMonSupplyStatusEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoEnvmonMib\CiscoEnvMonTemperatureStatusEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoMemoryPoolMib\CiscoMemoryPoolEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoProcessMib\CpmCPUTotalEntry;
use OpenSolutions\Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use OpenSolutions\Parley\Snmp\Mib\EntitySensorMib\EntPhySensorEntry;
use OpenSolutions\Parley\Snmp\Mib\EntityStateMib\EntStateEntry;
use OpenSolutions\Parley\Snmp\Mib\ExtremeSoftwareMonitorMib\ExtremeCpuMonitorSystemEntry;
use OpenSolutions\Parley\Snmp\Mib\ExtremeSoftwareMonitorMib\ExtremeMemoryMonitorSystemEntry;
use OpenSolutions\Parley\Snmp\Mib\ExtremeSystemMib;
use OpenSolutions\Parley\Snmp\Mib\ExtremeSystemMib\ExtremeFanStatusEntry;
use OpenSolutions\Parley\Snmp\Mib\ExtremeSystemMib\ExtremePowerSupplyEntry;
use OpenSolutions\Parley\Snmp\Mib\FoundrySnAgentMib;
use OpenSolutions\Parley\Snmp\Mib\FoundrySnAgentMib\SnAgentBrdEntry;
use OpenSolutions\Parley\Snmp\Mib\FoundrySnAgentMib\SnAgentCpuUtilEntry;
use OpenSolutions\Parley\Snmp\Mib\FoundrySnAgentMib\SnAgentTemp2Entry;
use OpenSolutions\Parley\Snmp\Mib\FoundrySnAgentMib\SnAgentTempEntry;
use OpenSolutions\Parley\Snmp\Mib\FoundrySnAgentMib\SnChasFan2Entry;
use OpenSolutions\Parley\Snmp\Mib\FoundrySnAgentMib\SnChasFanEntry;
use OpenSolutions\Parley\Snmp\Mib\FoundrySnAgentMib\SnChasPwrSupply2Entry;
use OpenSolutions\Parley\Snmp\Mib\FoundrySnAgentMib\SnChasPwrSupplyEntry;
use OpenSolutions\Parley\Snmp\Mib\HostResourcesMib\HrProcessorEntry;
use OpenSolutions\Parley\Snmp\Mib\HostResourcesMib\HrStorageEntry;
use OpenSolutions\Parley\Snmp\Mib\JuniperMib\JnxOperatingEntry;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

final class HealthTest extends TestCase
{
    /**
     * Arista, NX-OS, etc. have the hardware in ENTITY-MIB, and other MIBs with the state of it
     */
    public function testStandard(): void
    {
        self::assertSame([
            'temperatures' => ['Inlet temperature sensor: 25.50 C '],
            'fans' => ['Fan Tray 1 Fan 1: ok 9000', 'Fan Tray 2 Fan 1: failed '],
            'powerSupplies' => ['PowerSupply1: ok ', 'PowerSupply2:  '],
            'processors' => ['Processor 1: 10', 'Processor 2: 30'],
            'memory' => ['RAM: 25% of 8192'],
        ], self::describe(Values::open(Values::device(
            Values::ARISTA,
            [],
            self::hardware(),
            Values::table(EntStateEntry::class, [10 => ['oper' => 3], 11 => ['oper' => 2], 20 => ['oper' => 3], 21 => ['oper' => 1]]),
            Values::table(HrProcessorEntry::class, [1 => ['load' => 10], 2 => ['load' => 30]]),
            Values::table(HrStorageEntry::class, [
                1 => self::storage('RAM', 2, 1024, 8, 2),
                2 => self::storage('/mnt/flash', 4, 1024, 100, 50),
            ]),
        ))->health));
    }

    /**
     * With net-snmp, what Linux uses for caches is not really in use
     */
    public function testLinuxMemory(): void
    {
        $rows = [
            1 => self::storage('Physical memory', 2, 1, 1000, 900),
            6 => self::storage('Memory buffers', 1, 1, 1000, 100),
            7 => self::storage('Cached memory', 1, 1, 300, 300),
        ];
        $memory = fn (array $rows) => Values::open(Values::device(Values::OTHER, [], Values::table(HrStorageEntry::class, $rows)))->health->memory;

        self::assertEquals([new Memory('Physical memory', 500, 1000)], $memory($rows));
        self::assertEquals([new Memory('Physical memory', 400, 1000)], $memory($rows + [11 => self::storage('Available memory', 1, 1, 600, 0)]));
    }

    public function testJunos(): void
    {
        $health = Values::open(Values::device(Values::JUNIPER, [], Values::table(JnxOperatingEntry::class, [
            '2.1.0.0' => ['operatingDescr' => 'PEM 0', 'operatingState' => 2, 'operatingTemp' => 39],
            '2.2.0.0' => ['operatingDescr' => 'PEM 1', 'operatingState' => 6, 'operatingTemp' => 0],
            '4.1.0.0' => ['operatingDescr' => 'Fan Tray 0 Fan 0', 'operatingState' => 5, 'operatingTemp' => 0],
            '9.1.0.0' => ['operatingDescr' => 'Routing Engine', 'operatingState' => 2, 'operatingTemp' => 45, 'operatingCPU' => 4, 'operatingBuffer' => 25, 'operatingDRAMSize' => 0, 'operatingMemory' => 1024],
        ])))->health;

        self::assertSame([
            'temperatures' => ['PEM 0: 39.00 C ', 'Routing Engine: 45.00 C '],
            'fans' => ['Fan Tray 0 Fan 0: warning '],
            'powerSupplies' => ['PEM 0: ok ', 'PEM 1: failed '],
            'processors' => ['Routing Engine: 4'],
            'memory' => ['Routing Engine: 25% of 1073741824'],
        ], self::describe($health));
        self::assertSame(['Fan Tray 0 Fan 0', 'PEM 1'], array_column($health->problems(), 'name'));
    }

    public function testExtreme(): void
    {
        $health = Values::open(Values::device(
            Values::EXTREME,
            [],
            Values::objects(ExtremeSystemMib::OBJECTS, ['extremeOverTemperatureAlarm' => 1, 'extremeCurrentTemperature' => 70]),
            Values::table(ExtremeFanStatusEntry::class, [101 => ['operational' => 1, 'speed' => 5000], 102 => ['operational' => 2], 103 => ['operational' => 2, 'present' => 2]]),
            Values::table(ExtremePowerSupplyEntry::class, [1 => ['supplyStatus' => 2], 2 => ['supplyStatus' => 3], 3 => ['supplyStatus' => 1], 4 => ['supplyStatus' => 4]]),
            Values::table(ExtremeCpuMonitorSystemEntry::class, [1 => ['utilization1min' => '12.6'], 2 => ['utilization1min' => 'n/a']]),
            Values::table(ExtremeMemoryMonitorSystemEntry::class, [1 => ['systemTotal' => '1000', 'systemFree' => '400']]),
        ))->health;

        self::assertSame([
            'temperatures' => ['System: 70.00 C alarm'],
            'fans' => ['Fan 101: ok 5000', 'Fan 102: failed ', 'Fan 103: absent '],
            'powerSupplies' => ['Power supply 1: ok ', 'Power supply 2: failed ', 'Power supply 3: absent ', 'Power supply 4: off '],
            'processors' => ['Slot 1: 13'],
            'memory' => ['Slot 1: 60% of 1024000'],
        ], self::describe($health));
    }

    public function testCiscoIos(): void
    {
        $values = Values::device(
            Values::CISCO,
            [],
            Values::table(CiscoEnvMonTemperatureStatusEntry::class, [1006 => ['statusDescr' => 'SW#1, Sensor#1, GREEN', 'statusValue' => 36, 'threshold' => 60]]),
            Values::table(CiscoEnvMonFanStatusEntry::class, [1035 => ['statusDescr' => 'Fan 0', 'state' => 1], 1036 => ['statusDescr' => 'Fan 1', 'state' => 6]]),
            Values::table(CiscoEnvMonSupplyStatusEntry::class, [1033 => ['statusDescr' => 'PS1', 'state' => 1], 1034 => ['statusDescr' => 'PS2', 'state' => 5]]),
            Values::table(CpmCPUTotalEntry::class, [1 => ['total1min' => 9, 'total1minRev' => 8]]),
            Values::table(CiscoMemoryPoolEntry::class, [1 => ['name' => 'Processor', 'valid' => 1, 'used' => 300, 'free' => 100], 2 => ['name' => 'Empty', 'used' => 0, 'free' => 0]]),
        );
        $expected = [
            'temperatures' => ['SW#1, Sensor#1, GREEN: 36.00 C ok'],
            'fans' => ['Fan 0: ok ', 'Fan 1: failed '],
            'powerSupplies' => ['PS1: ok ', 'PS2: absent '],
            'processors' => ['Processor 1: 8'],
            'memory' => ['Processor: 75% of 400'],
        ];
        self::assertSame($expected, self::describe(Values::open($values)->health));

        // more than 4 GB does not fit in the older table, nor in the older column of the newer one
        $values += Values::table(CempMemPoolEntry::class, ['1.1' => [
            'name' => 'Processor',
            'used' => 4294967295,
            'free' => 4294967295,
            'hcUsed' => new Value(ValueType::Counter64, 6_000_000_000),
            'hcFree' => new Value(ValueType::Counter64, 6_000_000_000),
        ]]);
        self::assertSame(['Processor: 50% of 12000000000'], self::describe(Values::open($values)->health)['memory']);
    }

    public function testCiscoNxos(): void
    {
        self::assertSame([
            'temperatures' => ['Inlet temperature sensor: 25.50 C '],
            'fans' => ['Fan Tray 1 Fan 1: ok 9000', 'Fan Tray 2 Fan 1: warning '],
            'powerSupplies' => ['PowerSupply1: ok ', 'PowerSupply2: off '],
            'processors' => ['Supervisor: 7'],
            'memory' => ['Supervisor: 25% of 4096'],
        ], self::describe(Values::open(Values::device(
            Values::CISCO,
            [],
            self::hardware(),
            Values::table(EntPhysicalEntry::class, [5 => ['descr' => 'Supervisor', 'class' => 9]]),
            Values::table(CefcFanTrayStatusEntry::class, [10 => ['operStatus' => 2], 11 => ['operStatus' => 4]]),
            Values::table(CefcFRUPowerStatusEntry::class, [20 => ['powerOperStatus' => 2], 21 => ['powerOperStatus' => 5]]),
            Values::table(CpmCPUTotalEntry::class, [1 => ['totalPhysicalIndex' => 5, 'total1minRev' => 7, 'memoryUsed' => 1, 'memoryFree' => 3]]),
        ))->health));
    }

    public function testNothing(): void
    {
        self::assertEquals(new Health(), Values::open(Values::device(Values::OTHER))->health);
    }

    /** @return array<string, Value> */
    private static function hardware(): array
    {
        $sensor = ['scale' => 9, 'operStatus' => 1];

        return Values::table(EntPhysicalEntry::class, [
            10 => ['descr' => 'Fan Tray 1 Fan 1', 'class' => 7],
            11 => ['descr' => 'Fan Tray 2 Fan 1', 'class' => 7],
            12 => ['descr' => 'Fan Tray 1 Fan 1 Sensor 1', 'class' => 8, 'containedIn' => 10],
            20 => ['descr' => 'PowerSupply1', 'class' => 6],
            21 => ['descr' => 'PowerSupply2', 'class' => 6],
            30 => ['descr' => 'Inlet temperature sensor', 'class' => 8],
            31 => ['descr' => 'DOM Temperature Sensor for Ethernet1', 'class' => 8],
        ]) + Values::table(EntPhySensorEntry::class, [
            12 => $sensor + ['type' => 10, 'precision' => 0, 'value' => 9000],
            30 => ['scale' => 9, 'type' => 8, 'precision' => 1, 'value' => 255], // which does not have a status
            31 => $sensor + ['type' => 8, 'precision' => 1, 'value' => 301],
        ]);
    }

    /** @return array<string, int|string|Value> */
    private static function storage(string $name, int $type, int $unit, int $size, int $used): array
    {
        return [
            'type' => new Value(ValueType::ObjectIdentifier, "1.3.6.1.2.1.25.2.1.$type"),
            'descr' => $name,
            'allocationUnits' => $unit,
            'size' => $size,
            'used' => $used,
        ];
    }

    /**
     * One device, with a slot for each module. Temperatures are in half degrees.
     */
    public function testFoundry(): void
    {
        self::assertSame([
            'temperatures' => ['CPU temperature: 40.50 C ', 'Slot 2 sensor 1: -2.50 C ', 'Slot 2 sensor 2: 30.00 C ', 'Slot 3 sensor 1: 25.00 C '],
            'fans' => ['Fan 1: ok ', 'Fan 2: failed ', 'Fan 3:  '],
            'powerSupplies' => ['Power supply 1: ok ', 'Power supply 2: failed '],
            'processors' => ['Slot 1 processor 1: 7', 'Slot 2 processor 1: 13'],
            'memory' => ['Management Module: 75% of 4294967296'],
        ], self::describe(Values::open(Values::device(
            Values::FOUNDRY,
            [],
            Values::table(SnAgentTempEntry::class, [
                '1.1' => ['sensorDescr' => 'CPU temperature', 'value' => 81],
                '1.2' => ['sensorDescr' => 'Not there', 'value' => 0],
                '2.1' => ['sensorDescr' => 'Line module', 'value' => -5],
                '2.2' => ['sensorDescr' => 'Line module', 'value' => 60],
                '3.1' => ['value' => 50],
            ]),
            Values::table(SnChasFanEntry::class, [1 => ['operStatus' => 2], 2 => ['operStatus' => 3], 3 => ['operStatus' => 1]]),
            Values::table(SnChasPwrSupplyEntry::class, [1 => ['operStatus' => 2], 2 => ['operStatus' => 3]]),
            Values::table(SnAgentCpuUtilEntry::class, [
                '1.1.1' => ['utilPercent' => 99],
                '1.1.60' => ['utilPercent' => 7],
                '1.1.300' => ['utilPercent' => 50],
                '2.1.60' => ['util100thPercent' => 1260],
            ]),
            Values::table(SnAgentBrdEntry::class, [
                1 => ['mainBrdDescription' => 'Management Module', 'memoryTotal' => 4294967296, 'memoryAvailable' => 1073741824],
                2 => ['mainBrdDescription' => 'Empty', 'memoryTotal' => 0, 'memoryAvailable' => 0],
            ]),
        ))->health));
    }

    /**
     * Which also has the tables for a single device, but just for one of the units
     */
    public function testFoundryStack(): void
    {
        $health = self::describe(Values::open(Values::device(
            Values::FOUNDRY,
            [],
            Values::table(SnAgentTempEntry::class, ['1.1' => ['value' => 81]]),
            Values::table(SnAgentTemp2Entry::class, ['1.1.1' => ['value' => 81], '2.1.1' => ['value' => 90]]),
            Values::table(SnChasFanEntry::class, [1 => ['operStatus' => 2]]),
            Values::table(SnChasFan2Entry::class, ['1.1' => ['operStatus' => 2], '2.1' => ['operStatus' => 3]]),
            Values::table(SnChasPwrSupplyEntry::class, [1 => ['operStatus' => 2]]),
            Values::table(SnChasPwrSupply2Entry::class, ['1.1' => ['operStatus' => 2], '2.1' => ['operStatus' => 3]]),
        ))->health);

        self::assertSame(['Unit 1 slot 1 sensor 1: 40.50 C ', 'Unit 2 slot 1 sensor 1: 45.00 C '], $health['temperatures']);
        self::assertSame(['Fan 1/1: ok ', 'Fan 2/1: failed '], $health['fans']);
        self::assertSame(['Power supply 1/1: ok ', 'Power supply 2/1: failed '], $health['powerSupplies']);
    }

    /**
     * Older ones only have a value for the whole device
     */
    public function testOlderFoundry(): void
    {
        $health = fn (array $objects) => self::describe(Values::open(Values::device(
            Values::FOUNDRY,
            [],
            Values::objects(FoundrySnAgentMib::OBJECTS, $objects),
        ))->health);
        $objects = [
            'snChasActualTemperature' => 131,
            'snChasWarningTemperature' => 130,
            'snChasShutdownTemperature' => 150,
            'snAgGblCpuUtil1MinAvg' => 12,
            'snAgGblDynMemTotal' => 3000000000,
            'snAgGblDynMemFree' => 1500000000,
        ];

        $found = $health($objects);
        self::assertSame(['Chassis: 65.50 C warning'], $found['temperatures']);
        self::assertSame(['System: 12'], $found['processors']);
        self::assertSame(['System: 50% of 3000000000'], $found['memory']);

        self::assertSame(['System: 25% of 1000'], $health(['snAgSystemDRAMTotal' => 1000, 'snAgSystemDRAMFree' => 750] + $objects)['memory']);
        // too big for the newer object
        self::assertSame(['System: 50% of 3000000000'], $health(['snAgSystemDRAMTotal' => -1294967296, 'snAgSystemDRAMFree' => 1500000000] + $objects)['memory']);
    }

    /** @return array<string, list<string>> */
    private static function describe(Health $health): array
    {
        $part = fn (HardwarePart $part) => "$part->name: {$part->status?->value} $part->speed";

        return [
            'temperatures' => array_map(fn (Temperature $t) => "$t->name: $t->reading {$t->reading->status?->value}", $health->temperatures),
            'fans' => array_map($part, $health->fans),
            'powerSupplies' => array_map($part, $health->powerSupplies),
            'processors' => array_map(fn (Processor $p) => "$p->name: $p->load", $health->processors),
            'memory' => array_map(fn (Memory $m) => "$m->name: $m->percentUsed% of $m->total", $health->memory),
        ];
    }
}
