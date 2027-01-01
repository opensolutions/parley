<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Eapi;

use Parley\Eapi\Client as EapiClient;
use Parley\Network\Device;
use Parley\Network\InventoryKind;
use Parley\Network\NetworkInterface;
use Parley\Network\Vlan;
use Parley\Snmp\Client as SnmpClient;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The same switch, an Arista 7280CR3A, recorded using both protocols within half an hour of each other
 */
final class SameAsSnmpTest extends TestCase
{
    private static Device $snmp;
    private static Device $eapi;

    public static function setUpBeforeClass(): void
    {
        self::$snmp = SnmpClient::replay(__DIR__ . '/../../fixtures/devices/arista-7280cr3a.txt')->device();
        self::$eapi = EapiClient::replay(__DIR__ . '/../../fixtures/eapi/arista-7280cr3a')->device();
    }

    public function testDevice(): void
    {
        self::assertSame(self::$snmp->name, self::$eapi->name);
        self::assertSame(self::$snmp->system->description, self::$eapi->system->description);
        self::assertEquals(self::$snmp->platform, self::$eapi->platform);
        self::assertCount(0, self::$eapi->problems());
    }

    /**
     * SNMP does not have its disk
     */
    public function testInventory(): void
    {
        $inventory = fn (Device $device) => $device->inventory->filter(fn ($item) => $item->kind !== InventoryKind::Storage)->map(
            fn ($item) => [$item->kind, $item->name, $item->model, $item->interface?->name, $item->serialNumber !== null],
        );

        self::assertCount(24, $inventory(self::$eapi));
        self::assertSame($inventory(self::$snmp), $inventory(self::$eapi));
    }

    /**
     * Including the keys, which are the ifIndex
     */
    #[TestWith(['name'])]
    #[TestWith(['descr'])]
    #[TestWith(['kind'])]
    #[TestWith(['type'])]
    #[TestWith(['adminStatus'])]
    #[TestWith(['operStatus'])]
    #[TestWith(['speed'])]
    #[TestWith(['mtu'])]
    #[TestWith(['duplex'])]
    #[TestWith(['errorDisabledReason'])]
    #[TestWith(['canHaveTransceiver'])]
    public function testInterfaces(string $property): void
    {
        $values = fn (Device $device) => $device->interfaces->map(fn (NetworkInterface $if) => $if->$property);

        self::assertCount(47, self::$eapi->interfaces);
        self::assertSame($values(self::$snmp), $values(self::$eapi));
    }

    public function testErrorsAndQueues(): void
    {
        $values = fn (Device $device) => $device->interfaces->physical()->map(fn (NetworkInterface $if) => [
            $if->statusChanges,
            $if->errorDetail?->fcs,
            $if->errorDetail?->symbol,
            // this is the sum of two places that packets are dropped
            array_map(fn ($queue) => [$queue->number, $queue->name, $queue->droppedPackets, $queue->droppedOctets], $if->queues),
        ]);

        self::assertSame($values(self::$snmp), $values(self::$eapi));
        self::assertSame(415732350, self::$eapi->interface('Ethernet19/1')->queues[1]->droppedPackets);
    }

    public function testLagsAndVlans(): void
    {
        $lags = fn (Device $device) => $device->lags->map(fn (NetworkInterface $if) => $if->members->pluck('name'));
        self::assertSame($lags(self::$snmp), $lags(self::$eapi));

        $lacp = fn (Device $device) => array_filter($device->interfaces->map(fn (NetworkInterface $if) => $if->lacp === null
            ? null
            : [$if->lacp->ours, $if->lacp->theirs, $if->lacp->partnerKey, $if->lacp->partnerPort, $if->lacp->partner !== null]));
        self::assertCount(11, $lacp(self::$eapi));
        self::assertEquals($lacp(self::$snmp), $lacp(self::$eapi));
        self::assertGreaterThan(200_000, self::$eapi->interface('Ethernet1/1')->lacp?->pdusReceived);

        $vlans = fn (Device $device) => array_map(fn (Vlan $vlan) => [$vlan->id, $vlan->tagged->pluck('name'), $vlan->untagged->pluck('name')], $device->vlans);
        self::assertSame($vlans(self::$snmp), $vlans(self::$eapi));
        self::assertSameSize(self::$snmp->macTable, self::$eapi->macTable);
        self::assertSame(8, count(self::$eapi->macTableFor(10)) - count(self::$eapi->macTableFor(10)->filter(fn ($entry) => $entry->interface?->name === 'Vxlan1')));
        self::assertNull(self::$eapi->spanningTree, 'No port uses it');
    }

    public function testNeighbours(): void
    {
        $neighbours = fn (Device $device) => array_filter($device->interfaces->map(
            fn (NetworkInterface $if) => array_map(fn ($neighbour) => [$neighbour->protocol, $neighbour->port, $neighbour->capabilities], $if->neighbours),
        ));

        self::assertCount(10, $neighbours(self::$eapi));
        self::assertEquals($neighbours(self::$snmp), $neighbours(self::$eapi));
    }

    public function testTransceivers(): void
    {
        $count = 0;
        foreach (self::$snmp->interfaces as $ifIndex => $snmp) {
            $eapi = self::$eapi->interfaces[$ifIndex];
            self::assertSame($snmp->transceiver === null, $eapi?->transceiver === null, (string) $snmp->name);
            self::assertSameSize($snmp->transceiver->lanes ?? [], $eapi->transceiver->lanes ?? []);
            self::assertEqualsWithDelta($snmp->transceiver?->temperature?->value, $eapi->transceiver?->temperature?->value, 2);

            foreach ($snmp->transceiver->lanes ?? [] as $i => $lane) {
                $theirs = $eapi->transceiver->lanes[$i] ?? null;
                self::assertEqualsWithDelta($lane->rxPower?->value, $theirs?->rxPower?->value, 1);
                self::assertSame($lane->rxPower?->status, $theirs->rxPower?->status);
                self::assertEqualsWithDelta($lane->txPower?->highAlarm, $theirs->txPower?->highAlarm, 0.02);
                $count++;
            }
        }
        self::assertGreaterThan(60, $count);

        // which SNMP does not have
        $if = self::$eapi->interface('Ethernet1/1');
        self::assertSame(['FLEXOPTIX', 'Q.161HG.10'], [$if->transceiver?->vendor, $if->transceiver?->model]);
        self::assertSame('400GBASE-FR4', self::$eapi->interface('Ethernet25/1')->media?->type);
    }

    public function testHealth(): void
    {
        $snmp = self::$snmp->health;
        $eapi = self::$eapi->health;

        self::assertSameSize($snmp->temperatures, $eapi->temperatures);
        self::assertSame(array_column($snmp->fans, 'name'), array_column($eapi->fans, 'name'));
        self::assertEqualsWithDelta($snmp->fans[0]->speed, $eapi->fans[0]->speed, 300);
        self::assertEquals($snmp->powerSupplies, $eapi->powerSupplies);
        self::assertSame($snmp->memory[0]->total, $eapi->memory[0]->total);

        $tables = fn (array $tables) => array_map(fn ($table) => "$table->name $table->feature $table->part", $tables);
        self::assertEqualsCanonicalizing($tables($snmp->tables), $tables($eapi->tables));
    }
}
