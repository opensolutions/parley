<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Network;

use Parley\Network\Capability;
use Parley\Network\Device;
use Parley\Network\Duplex;
use Parley\Network\HardwareStatus;
use Parley\Network\HardwareTable;
use Parley\Network\InterfaceKind;
use Parley\Network\InventoryKind;
use Parley\Network\MacTableCollection;
use Parley\Network\MacTableEntry;
use Parley\Network\NeighbourProtocol;
use Parley\Network\NetworkInterface;
use Parley\Network\ReadingStatus;
use Parley\Network\StpProtocol;
use Parley\Snmp\Client;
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
     * This has everything that we ask for, other than addresses
     */
    public function testArista7280Cr3a(): void
    {
        $device = self::device('arista-7280cr3a');

        self::assertSame(['Arista', 'DCS-7280CR3A-24D12', 'EOS', '4.35.7M'], [$device->platform->vendor, $device->platform->model, $device->platform->os, $device->platform->osVersion]);
        self::assertSame(['physical' => 37, 'lag' => 8, 'loopback' => 1, 'tunnel' => 1], self::kinds($device));
        self::assertSame(['Ethernet5/1', 'Ethernet7/1', 'Ethernet11/1'], self::lags($device)['Port-Channel3']);

        $if = $device->interface('Ethernet13/1');
        self::assertSame([7, 1, 0], [$if->errorDetail?->fcs, $if->errorDetail?->symbol, $if->errorDetail?->tooLong]);
        self::assertSame(Duplex::Full, $if->duplex);
        self::assertSame(8, $if->statusChanges);
        self::assertNull($if->errorDisabledReason);
        self::assertTrue($if->counters->is64Bit);

        // this end asks for fast, but the other does not
        $lacp = $device->interface('Ethernet1/1')->lacp;
        self::assertTrue($lacp?->isWorking());
        self::assertSame([true, false], [$lacp->ours->isFast, $lacp->theirs->isFast]);
        self::assertSame([379, 313, 6111266, 203907], [$lacp->partnerKey, $lacp->partnerPort, $lacp->pdusReceived, $lacp->pdusSent]);
        self::assertNull($device->interface('Ethernet19/1')->lacp, 'Not in a LAG');

        self::assertSame([[1, -1.34, 1.78, 44.16], [2, -0.57, 2.22, 44.16], [3, -0.26, 2.08, 43.08], [4, -0.4, 1.94, 43.08]], self::lanes($device->interface('Ethernet1/1')));
        self::assertCount(42, $device->health->temperatures);
        self::assertSame(7687, $device->health->fans[0]->speed);
        self::assertSame([HardwareStatus::Ok, HardwareStatus::Ok], array_column($device->health->powerSupplies, 'status'));

        $queues = $device->interface('Ethernet19/1')->queues;
        self::assertCount(16, $queues);
        self::assertSame([1, 'unicast', 415732350], [$queues[1]->number, $queues[1]->name, $queues[1]->droppedPackets]);

        self::assertCount(113, $device->health->tables);
        $table = array_find($device->health->tables, fn (HardwareTable $table) => $table->feature === 'TunnelTermination');
        self::assertSame(['InLIF', 32, 224, 32, 12.5], [$table?->name, $table?->used, $table?->free, $table?->highest, $table?->percentUsed]);
        self::assertNotNull($device->lastConfigChange?->time);

        self::assertSame([1, 10, 30, 70, 999, 3074, 3075, 3076], array_keys($device->vlans));
        self::assertCount(8, $device->vlans[10]->untagged);
        self::assertSame(126, self::macs($device->macTable)['Vxlan1']);
        self::assertSame(['neighbour1', 'Ethernet51/1'], [$device->interface('Ethernet19/1')->neighbours[0]->name, $device->interface('Ethernet19/1')->neighbours[0]->port]);
        self::assertCount(0, $device->problems());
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
        self::assertSame([[1, -6.0, -1.65, 30.0]], self::lanes($device->interface('1:3')));
        self::assertSame([[1, -40.0, -40.0, 0.0]], self::lanes($device->interface('1:10')), 'This is down');

        self::assertSame('40GBASE-X', $device->interface('1:49')->media?->type, 'One of their own types');
        self::assertSame('Q.A8540G.1', $device->interface('1:49')->transceiver?->model);
        self::assertSame(
            [[1, -2.0, null, 7.0], [2, -2.0, null, 7.0], [3, -2.0, null, 7.0], [4, -2.0, null, 6.0]],
            self::lanes($device->interface('1:49')),
        );

        // BRIDGE-MIB, which does not have the VLAN. 1:49 is in a number of them.
        self::assertCount(84, $device->macTable);
        self::assertSame(['1:49' => 68], self::macs($device->macTableFor(72)));
        self::assertSame([12, 12], $device->interface('1:14')->macTable->pluck('vlan'));
        self::assertCount(68, $device->interface('1:53')->macTable, 'It is in a LAG');
        self::assertSame(['1:47', '1:49'], $device->vlans[12]->tagged->pluck('name'));

        self::assertSame(['neighbour1', 'Ethernet17/1'], [$device->interface('1:49')->neighbours[0]->name, $device->interface('1:49')->neighbours[0]->port]);
        self::assertNull($device->spanningTree, 'It is not running');
        self::assertCount(6, $device->health->fans);
        self::assertCount(2, $device->health->powerSupplies);
        self::assertSame(2 ** 31, $device->health->memory[0]->total);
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
        self::assertSame([[1, -4.8, 2.2, 84.2]], self::lanes($device->interface('Gi1/4')));
        self::assertNull($device->interface('Gi0/1')->canHaveTransceiver, 'It does not say that this is fixed');

        self::assertCount(19, $device->vlans);
        self::assertSame(['Gi0/13'], $device->vlans[130]->untagged->pluck('name'));
        self::assertSame(['Po1', 'Gi0/11', 'Gi0/21', 'Gi0/23', 'Gi0/24', 'Gi1/4'], $device->vlans[6]->tagged->pluck('name'));
        self::assertSame(130, $device->interface('Gi0/13')->untaggedVlan?->id);
        self::assertSame([140, 141, 142, 143, 144, 150], array_keys($device->interface('Gi0/12')->taggedVlans));

        // from LLDP, with what only CDP has
        $neighbour = $device->interface('Gi1/4')->neighbours[0];
        self::assertCount(1, $device->interface('Gi1/4')->neighbours);
        self::assertSame(['neighbour9', 'Gi1/1', 'cisco WS-C3560X-48', 999], [$neighbour->name, $neighbour->port, $neighbour->platform, $neighbour->nativeVlan]);
        self::assertSame(['neighbour8', 'neighbour8'], array_map(
            fn (NetworkInterface $if) => $if->neighbours[0]->name,
            array_values($device->interface('Po1')->members->all()),
        ));

        self::assertSame(StpProtocol::RapidPvst, $device->spanningTree?->protocol);
        self::assertTrue($device->spanningTree->isRoot());
        self::assertSame(array_keys($device->vlans), array_keys($device->spanningTree->instances), 'One for each VLAN');
        // it is only the root of VLAN 1
        self::assertSame([1], array_keys(array_filter($device->spanningTree->instances, fn ($tree) => $tree->isRoot === true)));
        self::assertSame(['Gi1/4', 'Po1'], [$device->spanningTree->instances[5]->rootPort?->name, $device->spanningTree->instances[144]->rootPort?->name]);
        self::assertSame(
            ['Po1 alternate blocking', 'Gi0/13 designated forwarding', 'Gi0/21 designated forwarding', 'Gi1/4 root forwarding'],
            array_values(array_map(fn ($port) => "{$port->interface->name} {$port->role?->value} {$port->state?->value}", $device->spanningTree->instances[130]->ports)),
        );

        // from the copy of BRIDGE-MIB for each VLAN
        self::assertCount(130, $device->macTable);
        self::assertSame(['Gi1/4' => 4, 'Gi0/13' => 1], self::macs($device->macTableFor(130)));
        self::assertSame(['Po1' => 5, 'Gi0/12' => 1], self::macs($device->vlans[144]->macTable));
        self::assertCount(5, $device->interface('Gi0/23')->macTable, 'It is in a LAG');

        self::assertSame(['SW#1, Sensor#1, GREEN', '26.00 C'], [$device->health->temperatures[0]->name, (string) $device->health->temperatures[0]->reading]);
        self::assertSame([HardwareStatus::Ok, HardwareStatus::Ok], array_column($device->health->powerSupplies, 'status'));
        self::assertSame(['WS-C3560X-24'], array_column($device->health->processors, 'name'));
        self::assertSame(['Processor', 'I/O', 'Driver text'], array_column($device->health->memory, 'name'));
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
            [2, -2.6, -0.5, 7.039],
            [3, -2.63, -0.6, 7.104],
            [4, -2.77, -0.58, 6.975],
        ], self::lanes($device->interface('et-0/0/26')));
        self::assertSame(ReadingStatus::Warning, $device->interface('xe-0/0/23')->transceiver?->lanes[0]->rxPower?->status);

        // copper, which does not measure anything
        self::assertSame('1000BASE-T', $device->interface('ge-0/0/2')->media?->type);
        self::assertTrue($device->interface('ge-0/0/2')->canHaveTransceiver);
        self::assertSame([], $device->interface('ge-0/0/2')->transceiver?->lanes);
        self::assertNull($device->interface('ge-0/0/2')->transceiver->temperature);

        // which the transceiver and the front of the switch both say
        self::assertSame(
            ['The device has a warning alarm', 'The disk / is 90.3% full', 'xe-0/0/23: light received is -0.59 dBm'],
            array_map(strval(...), $device->problems()->all()),
        );
        self::assertSame(1445496, $device->interface('ge-0/0/3')->errorDetail?->tooLong);
        self::assertTrue($device->interface('xe-0/0/15')->lacp?->isWorking(), 'These are from its units');
        self::assertNull($device->interface('et-0/0/26')->lacp, 'A static LAG');
        self::assertSame('user1', $device->lastConfigChange?->user);
        self::assertSame(['best-effort', 273706533], [$device->interface('ge-0/0/3')->queues[0]->name, $device->interface('ge-0/0/3')->queues[0]->droppedPackets]);

        $health = $device->health;
        self::assertSame([25, 25], array_column($health->processors, 'load'));
        self::assertSame(['FPC: EX4600-40F @ 0/*/*', 'Routing Engine 0'], array_column($health->memory, 'name'));
        self::assertSame([71.0, 71.0], array_column($health->memory, 'percentUsed'));
        self::assertSame('48.00 C', (string) $health->temperatures[3]->reading);
        self::assertCount(5, $health->fans);
        self::assertSame(['Power Supply 0 @ 0/0/*', 'Power Supply 1 @ 0/1/*'], array_column($health->powerSupplies, 'name'));
        self::assertSame(HardwareStatus::Ok, $health->powerSupplies[0]->status);
        self::assertSame([], $health->problems());

        // a version of Junos which does not say which table of addresses is for which VLAN
        self::assertCount(130, $device->macTable);
        self::assertSame(['xe-0/0/22' => 28, 'ge-0/0/18' => 21], self::macs($device->macTableFor(301)));
        self::assertSame(['ge-0/0/4' => 1, 'ae0' => 1], self::macs($device->vlans[4003]->macTable));
        self::assertCount(17, $device->macTable->filter(fn ($entry) => $entry->vlan === null), 'These are in no VLAN');
        self::assertCount(28, $device->interface('xe-0/0/22')->macTable);

        self::assertCount(56, $device->vlans);
        self::assertSame('default', $device->vlans[1]->name);
        self::assertSame(['ge-0/0/4'], $device->vlans[4003]->untagged->pluck('name'));
        self::assertSame(4003, $device->interface('ge-0/0/4')->untaggedVlan?->id);

        // these are the two links to the same switch
        self::assertSame(['neighbour1', 'neighbour1'], array_map(
            fn (NetworkInterface $if) => $if->neighbours[0]->name,
            array_values($device->interface('ae1')->members->all()),
        ));
    }

    /**
     * 188 of its interfaces have the type of a LAG. The router's "show lacp interfaces" confirms the members of both LAGs.
     */
    public function testJuniperMx204(): void
    {
        $device = self::device('juniper-mx204');

        self::assertSame(16, self::kinds($device)['physical']);
        self::assertSame(1947, self::kinds($device)['subinterface']);
        self::assertSame(['ae0' => ['et-0/0/2'], 'ae1' => ['xe-0/1/5']], self::lags($device));

        // a 40G transceiver which is four 10G ports
        foreach (['xe-0/0/1:0', 'xe-0/0/1:1', 'xe-0/0/1:2', 'xe-0/0/1:3'] as $name) {
            self::assertSame('40GBASE-LR4', $device->interface($name)->media?->type);
            self::assertCount(1, self::lanes($device->interface($name)));
        }
        self::assertSame([[1, -40.04, null, 0.0]], self::lanes($device->interface('xe-0/0/1:1')));
        self::assertCount(4, self::lanes($device->interface('et-0/0/2')));
    }

    public function testMikrotikRb5009(): void
    {
        $device = self::device('mikrotik-rb5009upr');

        self::assertCount(17, $device->interfaces);
        self::assertCount(9, $device->interfaces->physical());
        self::assertSame(InterfaceKind::Loopback, $device->interface('lo')->kind);
        self::assertSame(2500, $device->interface('ether1')->speed);
        self::assertSame([0, 66], [$device->interface('ether1')->errorDetail?->fcs, $device->interface('ether5')->statusChanges]);
        self::assertNull($device->interface('ether1')->canHaveTransceiver);

        // the port for an SFP, which has nothing in it
        $cage = $device->interfaces->filter(fn ($if) => $if->canHaveTransceiver === true);
        self::assertSame([null], $cage->pluck('transceiver'));

        // the same router, on a port and on a VLAN
        [$neighbour] = $device->interface('ether4')->neighbours;
        self::assertSame(
            [NeighbourProtocol::Lldp, 'neighbour1', 'ether1', 'MikroTik', [Capability::Bridge, Capability::Router]],
            [$neighbour->protocol, $neighbour->name, $neighbour->port, $neighbour->platform, $neighbour->capabilities],
        );
        $others = $device->interfaces[16]->neighbours ?? [];
        self::assertCount(6, $others);
        self::assertSame($neighbour->chassisId, $others[5]->chassisId);
        self::assertSame(NeighbourProtocol::Mndp, $others[5]->protocol);

        self::assertSame(['cpu-temperature' => 40.0], array_map(fn ($reading) => $reading->value, array_column($device->health->temperatures, 'reading', 'name')));
        self::assertSame([16.2], array_column($device->health->memory, 'percentUsed'));
        self::assertSame(['system disk' => 4.9], array_column($device->health->disks, 'percentUsed', 'name'));
        self::assertCount(41, $device->macTable);
        self::assertNull($device->spanningTree, 'It has all of the ports, but is not running');
        self::assertSame([], $device->vlans);
        self::assertSame(9, $device->routeCount?->ipv4);
        self::assertCount(0, $device->problems());
    }

    /**
     * The description of both Junipers has been changed, and so have all serial numbers
     */
    #[TestWith(['arista-7280', 'Arista', 'DCS-7280SR-48C6', 'EOS', '4.18.0F', null])]
    #[TestWith(['cisco', 'Cisco Systems', 'WS-C3560X-24T-L', 'IOS', '15.2(4)E10', '2020-03-31'])]
    #[TestWith(['extreme', 'Extreme Networks', 'X670G2-48x-4q', 'ExtremeXOS', '22.6.1.4', '2018-09-06'])]
    #[TestWith(['juniper-ex4600', 'Juniper Networks', 'EX4600-40F', 'JUNOS', '20.4R3.8', null])]
    #[TestWith(['juniper-mx204', 'Juniper Networks', 'MX204', 'JUNOS', '23.4R2-S5.6', null])]
    #[TestWith(['mikrotik-rb5009upr', 'MikroTik', 'RB5009UPr+S+', 'RouterOS', '7.25.3', null])]
    public function testPlatforms(string $name, string $vendor, string $model, string $os, string $version, ?string $date): void
    {
        $platform = self::device($name)->platform;

        self::assertSame(
            [$vendor, $model, $os, $version, $date, match ($name) {
                'arista-7280' => null,
                'mikrotik-rb5009upr' => 'SERIAL2', // the first is a USB controller's
                default => 'SERIAL1',
            }],
            [$platform->vendor, $platform->model, $platform->os, $platform->osVersion, $platform->osDate?->format('Y-m-d'), $platform->serialNumber],
        );
    }

    #[TestWith(['arista-7280cr3a', ['chassis' => 1, 'power-supply' => 2, 'transceiver' => 21]])]
    #[TestWith(['cisco', ['chassis' => 1, 'power-supply' => 2, 'module' => 1, 'transceiver' => 2]])]
    #[TestWith(['extreme', ['chassis' => 1, 'power-supply' => 2, 'fan' => 1, 'transceiver' => 22]])]
    #[TestWith(['juniper-ex4600', ['chassis' => 1, 'power-supply' => 1, 'module' => 2, 'transceiver' => 20]])]
    #[TestWith(['juniper-mx204', ['chassis' => 1, 'power-supply' => 2, 'module' => 1, 'transceiver' => 12]])]
    public function testInventory(string $name, array $expected): void
    {
        $device = self::device($name);

        self::assertEquals($expected, array_count_values(array_map(fn ($item) => $item->kind->value, $device->inventory->all())));
        self::assertSame($device->platform->serialNumber, $device->inventory->ofKind(InventoryKind::Chassis)[0]?->serialNumber);
        foreach ($device->inventory as $item) {
            self::assertNotNull($item->serialNumber);
            self::assertNotNull($item->model);
            self::assertNotSame('', $item->name);
            self::assertSame($item->kind === InventoryKind::Transceiver, $item->interface !== null);
        }
        foreach ($device->inventory->ofKind(InventoryKind::Transceiver) as $item) {
            self::assertSame($item->interface?->transceiver?->serialNumber, $item->serialNumber, $item->name);
            self::assertSame($item->interface?->transceiver?->model, $item->model);
        }
    }

    public function testDisks(): void
    {
        $disks = fn (string $name) => array_column(self::device($name)->health->disks, 'percentUsed', 'name');

        self::assertSame(['Flash' => 1.2, 'Tmp' => 0.0, 'Root' => 1.2, 'Log' => 2.7, 'Core' => 0.0], $disks('arista-7280cr3a'));
        self::assertSame(
            ['/', '/config', '/var', '/tmp', '/var/tmp', '/var/log', '/altconfig', '/user', '/var/mfs/var/run', '/var/rundb'],
            array_keys($disks('juniper-ex4600')),
            'Not those which are part of Junos, which are always full',
        );
        self::assertSame(['/' => 22.7, '/config' => 0.0, '/var' => 2.4], array_slice($disks('juniper-mx204'), 0, 3));
        self::assertSame([], $disks('cisco'));
    }

    private static function device(string $name): Device
    {
        return Client::replay(__DIR__ . "/../../fixtures/devices/$name.txt")->device();
    }

    /**
     * @return array<string, int> How many there are by interface
     */
    private static function macs(MacTableCollection $entries): array
    {
        return array_count_values(array_map(fn (MacTableEntry $entry) => (string) $entry->interface?->name, $entries->all()));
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
