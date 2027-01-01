<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Snmp\Discovery;

use Parley\Network\HardwareStatus;
use Parley\Network\InventoryKind;
use Parley\Network\NeighbourProtocol;
use Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use Parley\Snmp\Mib\LldpMib\LldpRemEntry;
use Parley\Snmp\Mib\MikrotikMib;
use Parley\Snmp\Mib\MikrotikMib\MtxrGaugeTableEntry;
use Parley\Snmp\Mib\MikrotikMib\MtxrInterfaceStatsEntry;
use Parley\Snmp\Mib\MikrotikMib\MtxrNeighborTableEntry;
use Parley\Snmp\Mib\MikrotikMib\MtxrOpticalTableEntry;
use Parley\Snmp\Mib\Snmpv2Mib;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * RouterOS. What it returns here is as in public recordings.
 */
final class MikrotikTest extends TestCase
{
    private const array PORTS = [1 => 'ether1', 2 => 'sfp-sfpplus1', 3 => 'sfp-sfpplus2', 4 => 'sfp-sfpplus3'];

    /** What it is running, and its serial number */
    private const string VERSION = '1.3.6.1.4.1.14988.1.1.4.4.0';
    private const string SERIAL = '1.3.6.1.4.1.14988.1.1.7.3.0';

    #[TestWith(['RouterOS CCR2004-1G-12S+2XS 7.24.2 (stable)', '7.24.2', 'CCR2004-1G-12S+2XS'])]
    #[TestWith(['RouterOS CRS317-1G-16S+', '6.44.2', 'CRS317-1G-16S+'])]
    #[TestWith(['someone changed this', '6.44.2', 'RB760iGS'])]
    public function testPlatform(string $description, string $version, string $model): void
    {
        $device = Values::open([
            ...Values::device(Values::MIKROTIK, [], Values::table(EntPhysicalEntry::class, [65536 => ['class' => 3, 'descr' => 'RouterOS 6.44.2 (stable) on RB760iGS', 'serialNum' => '']])),
            Snmpv2Mib::OBJECTS['sysDescr'] . '.0' => new Value(ValueType::OctetString, $description),
            self::VERSION => new Value(ValueType::OctetString, '6.44.2'),
            self::SERIAL => new Value(ValueType::OctetString, 'SERIAL1'),
        ]);

        self::assertSame(
            ['MikroTik', 'RouterOS', $version, $model, 'SERIAL1'],
            [$device->platform->vendor, $device->platform->os, $device->platform->osVersion, $device->platform->model, $device->platform->serialNumber],
        );
        self::assertSame([[InventoryKind::Chassis, $model, 'SERIAL1']], $device->inventory->map(fn ($item) => [$item->kind, $item->model, $item->serialNumber]));
    }

    public function testTransceivers(): void
    {
        $device = Values::open(Values::device(Values::MIKROTIK, self::PORTS, Values::table(MtxrOpticalTableEntry::class, [
            // the index is not always the ifIndex
            20 => [
                'name' => 'sfp-sfpplus1', 'rxLoss' => 0, 'wavelength' => 131000, 'temperature' => 43, 'supplyVoltage' => 3263, 'txBiasCurrent' => 37,
                'txPower' => -2500, 'rxPower' => -7217, 'vendorName' => 'FLEXOPTIX', 'vendorSerial' => 'SERIAL1', 'vendorPartNumber' => 'P.1396.10',
            ],
            21 => ['name' => 'sfp-sfpplus2', 'temperature' => 54, 'supplyVoltage' => 3352, 'vendorName' => 'MikroTik', 'vendorSerial' => 'SERIAL2', 'vendorPartNumber' => 'S+RJ10'],
            22 => ['name' => 'sfp-sfpplus3', 'temperature' => 0, 'supplyVoltage' => 0, 'vendorName' => '', 'vendorSerial' => ''],
        ])));

        $optic = $device->interface('sfp-sfpplus1')->transceiver;
        self::assertSame(['FLEXOPTIX', 'P.1396.10', 'SERIAL1'], [$optic?->vendor, $optic?->model, $optic?->serialNumber]);
        self::assertSame(['43.00 C', '3.26 V'], [(string) $optic?->temperature, (string) $optic?->voltage]);
        self::assertSame([-7.217, -2.5, 37.0], [$optic?->lanes[0]->rxPower?->value, $optic?->lanes[0]->txPower?->value, $optic?->lanes[0]->bias?->value]);

        self::assertSame([], $device->interface('sfp-sfpplus2')->transceiver?->lanes, 'Copper');
        self::assertNull($device->interface('sfp-sfpplus3')->transceiver, 'Empty');
        self::assertSame([null, true, true, true], array_values($device->interfaces->map(fn ($if) => $if->canHaveTransceiver)));
        self::assertSame(['SERIAL1', 'SERIAL2'], $device->inventory->ofKind(InventoryKind::Transceiver)->pluck('serialNumber'));
    }

    public function testNoLight(): void
    {
        $row = ['name' => 'sfp-sfpplus1', 'wavelength' => 131000, 'temperature' => 43, 'txPower' => -2500, 'rxPower' => 0];
        $light = fn (int $loss) => Values::open(Values::device(Values::MIKROTIK, self::PORTS, Values::table(MtxrOpticalTableEntry::class, [2 => $row + ['rxLoss' => $loss]])))
            ->interface(2)->transceiver?->lanes[0]->rxPower?->value;

        self::assertSame(-40.0, $light(1));
        self::assertNull($light(0), 'It does not say');
    }

    public function testHealth(): void
    {
        $health = fn (int $fans, int $first) => Values::open(Values::device(Values::MIKROTIK, [], Values::table(MtxrGaugeTableEntry::class, [
            13 => ['name' => 'voltage', 'value' => 243, 'unit' => 3],
            17 => ['name' => 'cpu-temperature', 'value' => 41, 'unit' => 1],
            54 => ['name' => 'fan-state', 'value' => $fans, 'unit' => 6],
            7001 => ['name' => 'fan1-speed', 'value' => $first, 'unit' => 2],
            7002 => ['name' => 'fan2-speed', 'value' => 3945, 'unit' => 2],
            7401 => ['name' => 'psu1-state', 'value' => 0, 'unit' => 6],
            7402 => ['name' => 'psu2-state', 'value' => 1, 'unit' => 6],
        ])))->health;

        $working = $health(0, 3825);
        self::assertSame([['cpu-temperature', '41.00 C']], array_map(fn ($t) => [$t->name, (string) $t->reading], $working->temperatures));
        self::assertSame([['fan1', HardwareStatus::Ok, 3825], ['fan2', HardwareStatus::Ok, 3945]], array_map(fn ($p) => [$p->name, $p->status, $p->speed], $working->fans));
        self::assertSame(['psu1' => HardwareStatus::Ok, 'psu2' => HardwareStatus::Failed], array_column($working->powerSupplies, 'status', 'name'));
        self::assertSame(['fan1', 'psu2'], array_column($health(1, 0)->problems(), 'name'));
        self::assertSame(['fan1', 'fan2', 'psu2'], array_column($health(1, 3825)->problems(), 'name'), 'It does not say which');
    }

    /**
     * Those before it had a table
     */
    public function testHealthOfOlderVersions(): void
    {
        $health = Values::open(Values::device(Values::MIKROTIK, [], Values::objects(MikrotikMib::OBJECTS, [
            'mtxrHlTemperature' => 350, 'mtxrHlProcessorTemperature' => 440, 'mtxrHlFanSpeed1' => 4200, 'mtxrHlPowerSupplyState' => 1, 'mtxrHlBackupPowerSupplyState' => 0,
        ])))->health;

        self::assertSame(['temperature' => '35.00 C', 'cpu-temperature' => '44.00 C'], array_map(strval(...), array_column($health->temperatures, 'reading', 'name')));
        self::assertSame([['fan1', null, 4200]], array_map(fn ($p) => [$p->name, $p->status, $p->speed], $health->fans));
        self::assertSame(['psu1' => HardwareStatus::Ok, 'psu2' => HardwareStatus::Failed], array_column($health->powerSupplies, 'status', 'name'));
    }

    public function testErrors(): void
    {
        $device = Values::open(Values::device(Values::MIKROTIK, self::PORTS, Values::table(MtxrInterfaceStatsEntry::class, [
            1 => ['name' => 'ether1', 'rxFCSError' => 5, 'rxAlignError' => 1, 'rxCodeError' => 2, 'rxTooLong' => 3, 'txLateCollision' => 4, 'linkDowns' => 7],
            2 => ['name' => 'sfp-sfpplus1'],
        ])));

        $errors = $device->interface('ether1')->errorDetail;
        self::assertSame([5, 1, 2, 3, 4], [$errors?->fcs, $errors?->alignment, $errors?->symbol, $errors?->tooLong, $errors?->lateCollisions]);
        self::assertSame(7, $device->interface('ether1')->statusChanges);
        self::assertNull($device->interface('sfp-sfpplus1')->errorDetail);
    }

    /**
     * What it has in LLDP-MIB does not say which interface it is, and old versions have the wrong index
     */
    #[TestWith(['0.0.'])]
    #[TestWith([''])]
    public function testNeighbours(string $before): void
    {
        $device = Values::open(Values::device(
            Values::MIKROTIK,
            self::PORTS,
            Values::table(MtxrNeighborTableEntry::class, [
                8 => ['interfaceID' => 2, 'ipAddress' => new Value(ValueType::IpAddress, '192.0.2.2'), 'identity' => 'switch2', 'platform' => 'MikroTik'],
                9 => ['interfaceID' => 1, 'ipAddress' => new Value(ValueType::IpAddress, '0.0.0.0'), 'macAddress' => "\x02\0\0\0\0\x09", 'identity' => 'router3', 'platform' => 'MikroTik', 'version' => '7.1.1'],
            ]),
            Values::table(LldpRemEntry::class, [$before . 8 => [
                'chassisIdSubtype' => 4, 'chassisId' => '02:00:00:00:00:AA', 'portIdSubtype' => 5, 'portId' => 'ether7', 'sysName' => "switch2\0\0\n00", 'sysDesc' => 'RouterOS 7',
            ]]),
        ));

        [$lldp] = $device->interface('sfp-sfpplus1')->neighbours;
        self::assertSame(
            [NeighbourProtocol::Lldp, 'switch2', 'ether7', '02:00:00:00:00:aa', ['192.0.2.2'], 'RouterOS 7', 'MikroTik'],
            [$lldp->protocol, $lldp->name, $lldp->port, $lldp->chassisId, $lldp->addresses, $lldp->description, $lldp->platform],
        );
        [$mndp] = $device->interface('ether1')->neighbours;
        self::assertSame(
            [NeighbourProtocol::Mndp, 'router3', null, '02:00:00:00:00:09', [], '7.1.1'],
            [$mndp->protocol, $mndp->name, $mndp->port, $mndp->chassisId, $mndp->addresses, $mndp->description],
        );
    }
}
