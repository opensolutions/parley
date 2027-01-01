<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Snmp\Discovery;

use Parley\Network\Device;
use Parley\Network\Lane;
use Parley\Network\ReadingStatus;
use Parley\Network\Transceiver;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\CiscoEntitySensorMib\EntSensorThresholdEntry;
use Parley\Snmp\Mib\CiscoEntitySensorMib\EntSensorValueEntry;
use Parley\Snmp\Mib\EntityMib\EntAliasMappingEntry;
use Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use Parley\Snmp\Mib\EntitySensorMib\EntPhySensorEntry;
use Parley\Snmp\Mib\IfMib\IfEntry;
use Parley\Snmp\Mib\JuniperDomMib\JnxDomCurrentEntry;
use Parley\Snmp\Mib\JuniperDomMib\JnxDomCurrentLaneEntry;
use Parley\Snmp\Transport\ReplayTransport;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

/**
 * See also RecordingsTest, which has real devices
 */
final class TransceiverTest extends TestCase
{
    private const string OBJECT_ID = '1.3.6.1.2.1.1.2.0';

    public function testJuniper(): void
    {
        $module = fn (string $column, int $ifIndex) => JnxDomCurrentEntry::COLUMNS[$column] . ".$ifIndex";
        $lane = fn (string $column, int $number) => JnxDomCurrentLaneEntry::COLUMNS[$column] . ".600.$number";
        $integers = [
            // one lane
            $module('currentRxLaserPower', 500) => -321,
            $module('currentTxLaserOutputPower', 500) => -250,
            $module('currentTxLaserBiasCurrent', 500) => 35120,
            $module('currentModuleTemperature', 500) => 41,
            $module('currentModuleVoltage', 500) => 3301,
            $module('currentRxLaserPowerLowAlarmThreshold', 500) => -1800,
            $module('currentRxLaserPowerLowWarningThreshold', 500) => -1600,
            $module('currentRxLaserPowerHighWarningThreshold', 500) => 50,
            $module('currentRxLaserPowerHighAlarmThreshold', 500) => 250,
            // all zero is no limits
            $module('currentModuleVoltageLowAlarmThreshold', 500) => 0,
            $module('currentModuleVoltageHighAlarmThreshold', 500) => 0,
            // two lanes, which use the limits of the module
            $module('currentRxLaserPower', 600) => 0,
            $module('currentModuleTemperature', 600) => 30,
            $module('currentModuleVoltage', 600) => 3300,
            $module('currentModuleTemperature', 700) => 0,
            $module('currentModuleVoltage', 700) => 0,
            $module('currentModuleVoltage', 800) => 3300,
            $module('currentRxLaserPower', 800) => 0,
            $module('currentTxLaserOutputPower', 800) => 0,
            $module('currentTxLaserBiasCurrent', 800) => 2,
            $module('currentRxLaserPowerLowAlarmThreshold', 600) => -1000,
        ];
        foreach ([0 => -100, 1 => -4000] as $number => $power) {
            $integers[$lane('currentLaneRxLaserPower', $number)] = $power;
            $integers[$lane('currentLaneTxLaserOutputPower', $number)] = 100;
            $integers[$lane('currentLaneTxLaserBiasCurrent', $number)] = 7000;
        }
        // as Junos does, and which is how we know what there is
        $alarms = [];
        foreach ([500, 600, 700, 800] as $ifIndex) {
            $alarms[$module('currentAlarms', $ifIndex)] = "\0\0\0";
            $integers[IfEntry::COLUMNS['index'] . ".$ifIndex"] = $ifIndex;
            $integers[IfEntry::COLUMNS['type'] . ".$ifIndex"] = 6;
        }
        $alarms += [$lane('currentLaneAlarms', 0) => "\0", $lane('currentLaneAlarms', 1) => "\x40"];
        $device = self::device('1.3.6.1.4.1.2636.1.1.1.2.109', $integers, $alarms);

        $one = $device->interface(500)->transceiver;
        self::assertNotNull($one);
        self::assertSame([[1, -3.21, -2.5, 35.12]], self::lanes($one));
        self::assertSame(ReadingStatus::Ok, $one->lanes[0]->rxPower?->status);
        self::assertSame(-18.0, $one->lanes[0]->rxPower->lowAlarm);
        self::assertSame('41.00 C', (string) $one->temperature);
        self::assertSame('3.30 V', (string) $one->voltage);
        self::assertNull($one->voltage?->status);

        // measures nothing
        $none = $device->interface(700)->transceiver;
        self::assertNotNull($none);
        self::assertNull($none->temperature);
        self::assertSame([], $none->lanes);

        // the laser is off
        self::assertSame([[1, null, null, 0.002]], self::lanes($device->interface(800)->transceiver));

        $two = $device->interface(600)->transceiver;
        self::assertSame([[1, -1.0, 1.0, 7.0], [2, -40.0, 1.0, 7.0]], self::lanes($two));
        self::assertSame(ReadingStatus::Ok, $two->lanes[0]->rxPower?->status);
        self::assertSame(ReadingStatus::Alarm, $two->lanes[1]->rxPower?->status);

    }

    /**
     * The names are as we understand NX-OS to have them. We have a recording of IOS, but not one of NX-OS.
     */
    public function testCisco(): void
    {
        $sensors = [
            1 => ['Ethernet1/49 Lane 1 Transceiver Receive Power Sensor', 14, 9, 2, -210],
            2 => ['Ethernet1/49 Lane 2 Transceiver Receive Power Sensor', 14, 9, 2, -1500],
            3 => ['Ethernet1/49 Lane 1 Transceiver Transmit Power Sensor', 14, 9, 2, 50],
            4 => ['Ethernet1/49 Lane 1 Transceiver Bias Current Sensor', 5, 8, 2, 3650],
            5 => ['Ethernet1/49 Transceiver Temperature Sensor', 8, 9, 1, 312],
            6 => ['Ethernet1/49 Transceiver Voltage Sensor', 4, 9, 2, 328],
            7 => ['Module 1 Temperature Sensor', 8, 9, 0, 40],
            8 => ['Ethernet1/4 Port Temperature Sensor', 8, 9, 0, 40],
            9 => ['Module 2 Temperature Sensor', 8, 9, 1, -32768],
        ];

        $integers = $strings = [];
        foreach ($sensors as $i => [$name, $type, $scale, $precision, $value]) {
            $strings[EntPhysicalEntry::COLUMNS['name'] . ".$i"] = $name;
            foreach (['type' => $type, 'scale' => $scale, 'precision' => $precision, 'value' => $value, 'status' => 1] as $column => $v) {
                $integers[EntSensorValueEntry::COLUMNS[$column] . ".$i"] = $v;
            }
        }
        // in any order, with the relation saying which side they are on
        foreach ([1 => [1, -1000], 2 => [3, 200], 3 => [1, -1400], 4 => [3, 400]] as $number => [$relation, $value]) {
            $integers[EntSensorThresholdEntry::COLUMNS['severity'] . ".2.$number"] = 20;
            $integers[EntSensorThresholdEntry::COLUMNS['relation'] . ".2.$number"] = $relation;
            $integers[EntSensorThresholdEntry::COLUMNS['value'] . ".2.$number"] = $value;
        }
        foreach ([4 => 'Ethernet1/4', 49 => 'Ethernet1/49'] as $ifIndex => $name) {
            $integers[IfEntry::COLUMNS['index'] . ".$ifIndex"] = $ifIndex;
            $integers[IfEntry::COLUMNS['type'] . ".$ifIndex"] = 6;
            $strings[IfEntry::COLUMNS['descr'] . ".$ifIndex"] = $name;
        }

        $device = self::device('1.3.6.1.4.1.9.12.3.1.3.1', $integers, $strings);
        self::assertNull($device->interface('Ethernet1/4')->transceiver, 'This is not optical');
        self::assertNotContains('Module 2 Temperature Sensor', array_column($device->health->temperatures, 'name'), 'IOS XR has this for no reading');
        self::assertContains('Module 1 Temperature Sensor', array_column($device->health->temperatures, 'name'));

        $transceiver = $device->interface('Ethernet1/49')->transceiver;
        self::assertNotNull($transceiver);
        self::assertSame([[1, -2.1, 0.5, 36.5], [2, -15.0, null, null]], self::lanes($transceiver));
        self::assertSame('31.20 C', (string) $transceiver->temperature);
        self::assertSame('3.28 V', (string) $transceiver->voltage);

        $rx = $transceiver->lanes[1]->rxPower;
        self::assertSame([-14.0, -10.0, 2.0, 4.0], [$rx?->lowAlarm, $rx?->lowWarning, $rx?->highWarning, $rx?->highAlarm]);
        self::assertSame(ReadingStatus::Alarm, $rx?->status);
    }

    public function testSensorsWhichAreNotWorkingAreIgnored(): void
    {
        $integers = [IfEntry::COLUMNS['index'] . '.8' => 8, IfEntry::COLUMNS['type'] . '.8' => 6];
        $strings = [IfEntry::COLUMNS['descr'] . '.8' => 'Ethernet8'];
        foreach (['RX' => [1, 1], 'TX' => [2, 2]] as $side => [$i, $status]) {
            $strings[EntPhysicalEntry::COLUMNS['descr'] . ".$i"] = "DOM $side Power Sensor for Ethernet8";
            foreach (['type' => 6, 'scale' => 8, 'precision' => 4, 'value' => 5000, 'operStatus' => $status] as $column => $v) {
                $integers[EntPhySensorEntry::COLUMNS[$column] . ".$i"] = $v;
            }
        }

        $transceiver = self::device('1.3.6.1.4.1.30065.1', $integers, $strings)->interface(8)->transceiver;

        self::assertNotNull($transceiver);
        self::assertSame([[1, -3.01, null, null]], self::lanes($transceiver));
        self::assertNull($transceiver->lanes[0]->rxPower?->status, 'There are no limits');
    }

    /**
     * Extreme's sensors are in the port rather than being named after it, and the units are not what they say
     */
    public function testExtreme(): void
    {
        $sensors = [
            10 => ['SFP RX Power Sensor', -6, 'ok'],
            11 => ['SFP TX Power Sensor', 6843, 'ok'],
            12 => ['SFP TX Bias Current Sensor', 29, 'ok'],
            20 => ['SFP RX Power Channel 1 Sensor', -9999, 'unavailable'],
            21 => ['SFP RX Power Channel 2 Sensor', -2, 'unavailable'],
            30 => ['SFP RX Power Sensor', 0, 'nonoperational'],
            40 => ['SFP RX Power Sensor', 0, 'unavailable'],
        ];
        $integers = $strings = $pointers = [];
        foreach ($sensors as $i => [$name, $value, $status]) {
            $strings[EntPhysicalEntry::COLUMNS['descr'] . ".$i"] = $name;
            $integers[EntPhysicalEntry::COLUMNS['containedIn'] . ".$i"] = intdiv($i, 10);
            foreach (['type' => 6, 'scale' => 7, 'precision' => 0, 'value' => $value] as $column => $v) {
                $integers[EntPhySensorEntry::COLUMNS[$column] . ".$i"] = $v;
            }
            $integers[EntPhySensorEntry::COLUMNS['operStatus'] . ".$i"] = ['ok' => 1, 'unavailable' => 2, 'nonoperational' => 3][$status];
        }
        foreach ([1, 2, 3, 4] as $port) {
            $integers[IfEntry::COLUMNS['index'] . ".100$port"] = 1000 + $port;
            $integers[IfEntry::COLUMNS['type'] . ".100$port"] = 6;
            $pointers[EntAliasMappingEntry::COLUMNS['mappingIdentifier'] . ".$port.0"] = "1.3.6.1.2.1.2.2.1.1.100$port";
        }
        $device = self::device('1.3.6.1.4.1.1916.2.195', $integers, $strings, $pointers);

        self::assertSame([[1, -6.0, -1.65, 29.0]], self::lanes($device->interface(1001)->transceiver));
        self::assertSame([[1, -40.0, null, null], [2, -2.0, null, null]], self::lanes($device->interface(1002)->transceiver));
        self::assertNull($device->interface(1003)->transceiver);
        self::assertNull($device->interface(1004)->transceiver);
    }

    /**
     * @return list<array{int, ?float, ?float, ?float}> Number, received, sent and bias
     */
    private static function lanes(?Transceiver $transceiver): array
    {
        self::assertNotNull($transceiver);

        return array_map(
            fn (Lane $l) => [$l->number, $l->rxPower?->value, $l->txPower?->value, $l->bias?->value],
            $transceiver->lanes,
        );
    }

    /**
     * @param array<string, int> $integers By OID
     * @param array<string, string> $strings By OID
     * @param array<string, string> $oids By OID
     */
    private static function device(string $objectId, array $integers, array $strings = [], array $oids = []): Device
    {
        return new Client(new ReplayTransport([
            self::OBJECT_ID => new Value(ValueType::ObjectIdentifier, $objectId),
            ...array_map(fn (int $v) => new Value(ValueType::Integer, $v), $integers),
            ...array_map(fn (string $v) => new Value(ValueType::OctetString, $v), $strings),
            ...array_map(fn (string $v) => new Value(ValueType::ObjectIdentifier, $v), $oids),
        ]))->device();
    }
}
