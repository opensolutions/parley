<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit\Network;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Network\Device;
use OpenSolutions\Snmp\Network\NetworkInterface;
use OpenSolutions\Snmp\Network\ReadingStatus;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Real devices, recorded by tools/record.php
 */
final class RecordingsTest extends TestCase
{
    /**
     * The recording does not have IEEE8023-LAG-MIB, and so the LAGs are from the interface stack
     */
    public function testArista7280(): void
    {
        $device = self::device('arista-7280');

        self::assertStringStartsWith('Arista Networks EOS version 4.18.0F', (string) $device->system->description);
        self::assertSame(['physical' => 55, 'lag' => 6, 'loopback' => 1, 'tunnel' => 1], self::kinds($device));
        self::assertSame([
            'Port-Channel1' => ['Ethernet6', 'Ethernet7'],
            'Port-Channel2' => ['Ethernet50/1'],
            'Port-Channel3' => ['Ethernet52/1'],
            'Port-Channel5' => ['Ethernet18', 'Ethernet20'],
            'Port-Channel1000' => ['Ethernet47', 'Ethernet48'],
            'Port-Channel1100' => [],
        ], self::lags($device));

        // Ethernet1 is an empty slot, which this says does not have a connector
        self::assertTrue($device->interface('Ethernet1')->isPhysical());
        self::assertTrue($device->interface('Ethernet1')->canHaveTransceiver);
        self::assertNull($device->interface('Ethernet1')->transceiver);
        self::assertNull($device->interface('Management1')->canHaveTransceiver);
        self::assertSame('100GBASE-LR4', $device->interface('Ethernet49/1')->media?->type);

        // four lanes, all fine. Ethernet49/2, etc. are not interfaces.
        $qsfp = $device->interface('Ethernet49/1')->transceiver;
        self::assertSame(['FLEXOPTIX', 'Q.161HG.10'], [$qsfp?->vendor, $qsfp?->model]);
        self::assertSame(['38.30 C', '3.29 V'], [(string) $qsfp->temperature, (string) $qsfp->voltage]);
        self::assertSame([
            [1, -1.56, 0.0, 42.2],
            [2, -0.15, -0.42, 47.27],
            [3, -0.76, 0.46, 47.26],
            [4, -1.15, 1.59, 44.06],
        ], self::lanes($device->interface('Ethernet49/1')));
        self::assertSame(ReadingStatus::Ok, $qsfp->lanes[0]->rxPower?->status);
        self::assertSame(-11.6, $qsfp->lanes[0]->rxPower->lowAlarm);

        // the laser has failed
        self::assertSame([[1, -33.98, -22.76, 0.0]], self::lanes($device->interface('Ethernet8')));
        self::assertSame(ReadingStatus::Alarm, $device->interface('Ethernet8')->transceiver?->lanes[0]->rxPower?->status);
    }

    /**
     * This does not support either of the standard ways to get LAGs. The config is:
     *
     *     enable sharing 49 grouping 49,53 algorithm address-based custom lacp
     *     enable sharing 8 grouping 8 algorithm address-based custom lacp
     *     enable sharing 16 grouping 16 algorithm address-based custom lacp
     *     enable sharing 37 grouping 37-38 algorithm address-based custom lacp
     */
    public function testExtremeX670(): void
    {
        $device = self::device('extreme');

        self::assertStringContainsString('X670G2-48x-4q) version 22.6.1.4', (string) $device->system->description);
        self::assertSame(['physical' => 65, 'other' => 4, 'vlan' => 5], self::kinds($device));
        self::assertSame([
            '1:8' => ['1:8'],
            '1:16' => ['1:16'],
            '1:37' => ['1:37', '1:38'],
            '1:49' => ['1:49', '1:53'],
        ], self::lags($device));

        self::assertSame('10GBASE-LR', $device->interface('1:3')->media?->type);
        // the CLI says -6.26, -1.65 and 30.00
        self::assertSame([[1, -6.0, -1.65, 29.0]], self::lanes($device->interface('1:3')));
        self::assertSame([[1, -40.0, -40.0, 0.0]], self::lanes($device->interface('1:10')), 'This is down');

        self::assertSame('40GBASE-X', $device->interface('1:49')->media?->type, 'One of their own types');
        self::assertSame('Q.A8540G.1', $device->interface('1:49')->transceiver?->model);
        self::assertSame(
            [[1, -2.0, null, 7.0], [2, -2.0, null, 7.0], [3, -2.0, null, 7.0], [4, -2.0, null, 6.0]],
            self::lanes($device->interface('1:49')),
        );
    }

    /**
     * This uses LACP, and the type of the LAG's own interface is not that of a LAG. It does not support MAU-MIB.
     * The switch's "show etherchannel summary" confirms the members.
     */
    public function testCisco3560E(): void
    {
        $device = self::device('cisco');

        self::assertStringContainsString('Version 15.2(4)E10', (string) $device->system->description);
        self::assertSame(['vlan' => 2, 'lag' => 1, 'physical' => 31, 'other' => 1], self::kinds($device));
        self::assertSame(['Po1' => ['Gi0/23', 'Gi0/24']], self::lags($device));

        self::assertSame('1000BASE-LX', $device->interface('Gi1/1')->media?->type);
        self::assertSame('GLC-LH-SM', $device->interface('GigabitEthernet1/1')->transceiver?->model);
        self::assertSame([[1, -4.8, 2.2, 84.4]], self::lanes($device->interface('Gi1/4')));
        self::assertNull($device->interface('Gi0/1')->canHaveTransceiver, 'It does not say that this is fixed');
    }

    /**
     * Junos has units of ports as the members, and ae2.32767 as another LAG. These are confirmed as what is configured.
     */
    public function testJuniperEx4600(): void
    {
        $device = self::device('juniper-ex4600');

        self::assertSame(20, self::kinds($device)['physical']);
        self::assertSame(3, self::kinds($device)['lag']);
        self::assertSame([
            'ae0' => ['et-0/0/24'],
            'ae1' => ['et-0/0/26', 'et-0/0/27'],
            'ae2' => ['xe-0/0/15'],
        ], self::lags($device));

        self::assertSame('40GBASE-SR4', $device->interface('et-0/0/26')->media?->type);
        self::assertSame([
            [1, -2.68, -0.47, 7.039],
            [2, -2.63, -0.59, 7.039],
            [3, -2.63, -0.6, 7.104],
            [4, -2.77, -0.48, 7.039],
        ], self::lanes($device->interface('et-0/0/26')));
        self::assertSame(ReadingStatus::Warning, $device->interface('xe-0/0/23')->transceiver?->lanes[0]->rxPower?->status);

        // copper, which does not measure anything
        self::assertSame('1000BASE-T', $device->interface('ge-0/0/2')->media?->type);
        self::assertTrue($device->interface('ge-0/0/2')->canHaveTransceiver);
        self::assertSame([], $device->interface('ge-0/0/2')->transceiver?->lanes);
        self::assertNull($device->interface('ge-0/0/2')->transceiver->temperature);
    }

    /**
     * 188 of its interfaces have the type of a LAG. The router's "show lacp interfaces" confirms the members of both LAGs.
     */
    public function testJuniperMx204(): void
    {
        $device = self::device('juniper-mx204');

        self::assertSame(16, self::kinds($device)['physical']);
        self::assertSame(1945, self::kinds($device)['subinterface']);
        self::assertSame(['ae0' => ['et-0/0/2'], 'ae1' => ['xe-0/1/5']], self::lags($device));

        // a 40G transceiver which is four 10G ports
        foreach (['xe-0/0/1:0', 'xe-0/0/1:1', 'xe-0/0/1:2', 'xe-0/0/1:3'] as $name) {
            self::assertSame('40GBASE-LR4', $device->interface($name)->media?->type);
            self::assertCount(1, self::lanes($device->interface($name)));
        }
        self::assertSame([[1, -40.04, null, 0.0]], self::lanes($device->interface('xe-0/0/1:1')));
        self::assertCount(4, self::lanes($device->interface('et-0/0/2')));
    }

    /**
     * The description of both Junipers has been changed. Serial numbers are not recorded.
     */
    #[TestWith(['arista-7280', 'Arista', 'DCS-7280SR-48C6', 'EOS', '4.18.0F', null])]
    #[TestWith(['cisco', 'Cisco Systems', 'WS-C3560X-24T-L', 'IOS', '15.2(4)E10', '2020-03-31'])]
    #[TestWith(['extreme', 'Extreme Networks', 'X670G2-48x-4q', 'ExtremeXOS', '22.6.1.4', '2018-09-06'])]
    #[TestWith(['juniper-ex4600', 'Juniper Networks', 'EX4600-40F', 'JUNOS', '20.4R3.8', null])]
    #[TestWith(['juniper-mx204', 'Juniper Networks', 'MX204', 'JUNOS', '23.4R2-S5.6', null])]
    public function testPlatforms(string $name, string $vendor, string $model, string $os, string $version, ?string $date): void
    {
        $platform = self::device($name)->platform;

        self::assertSame(
            [$vendor, $model, $os, $version, $date, null],
            [$platform->vendor, $platform->model, $platform->os, $platform->osVersion, $platform->osDate?->format('Y-m-d'), $platform->serialNumber],
        );
    }

    private static function device(string $name): Device
    {
        return Client::replay(__DIR__ . "/../../fixtures/devices/$name.txt")->device();
    }

    /**
     * @return array<string, int>
     */
    private static function kinds(Device $device): array
    {
        return array_count_values($device->interfaces->map(fn (NetworkInterface $if) => $if->kind->value));
    }

    /**
     * @return array<string, list<string|null>>
     */
    private static function lags(Device $device): array
    {
        $lags = [];
        foreach ($device->lags as $lag) {
            $lags[(string) $lag->name] = $lag->members->pluck('name');
        }

        return $lags;
    }

    /**
     * @return list<array{int, ?float, ?float, ?float}> Number, received, sent and bias
     */
    private static function lanes(NetworkInterface $interface): array
    {
        self::assertNotNull($interface->transceiver);

        return array_map(
            fn ($lane) => [$lane->number, $lane->rxPower?->value, $lane->txPower?->value, $lane->bias?->value],
            $interface->transceiver->lanes,
        );
    }
}
