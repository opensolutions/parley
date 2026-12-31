<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Mib;

use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Exception\NoSuchRowException;
use OpenSolutions\Parley\Snmp\Mib\IANAifTypeMib\IANAifType;
use OpenSolutions\Parley\Snmp\Mib\IfMib;
use OpenSolutions\Parley\Snmp\Mib\IfMib\IfOperStatus;
use OpenSolutions\Parley\Snmp\Mib\IfMib\IfRcvAddressType;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Snmp\Type\PhysAddress;
use OpenSolutions\Parley\Snmp\Type\RowStatus;
use PHPUnit\Framework\TestCase;

/**
 * Tests the generated classes, and so also Mib, Row, SingleRow and ConvertsValues
 */
final class IfMibTest extends TestCase
{
    private IfMib $mib;

    protected function setUp(): void
    {
        $this->mib = Client::replay(__DIR__ . '/../../../fixtures/router01.txt')->mibs()->ifMib();
    }

    public function testScalars(): void
    {
        self::assertSame(3, $this->mib->ifNumber());
        self::assertNull($this->mib->ifTableLastChange());
    }

    public function testInterfacesAreKeyedByIfIndex(): void
    {
        $names = [];
        foreach ($this->mib->ifTable() as $index => $if) {
            self::assertSame($index, $if->index);
            $names[$index] = $if->name;
        }

        self::assertSame([1 => 'lo', 2 => 'ge-0/0/1', 10 => 'a "quoted" name'], $names);
    }

    public function testValuesAreConvertedToPhpTypes(): void
    {
        $if = $this->mib->ifEntry(2);

        self::assertSame('ge-0/0/1', $if->name);
        self::assertSame(IfOperStatus::lowerLayerDown, $if->operStatus);
        self::assertSame(IANAifType::ethernetCsmacd, $if->type);
        self::assertSame('00:00:5e:00:53:01', (string) $if->physAddress);
        self::assertSame(42.0, $if->lastChange?->seconds);
        self::assertSame(4294967295, $if->inOctets);
        self::assertSame(PHP_INT_MAX, $if->hcInOctets);
        self::assertSame(400000, $if->highSpeed);
        self::assertTrue($if->promiscuousMode);
        self::assertFalse($this->mib->ifEntry(1)->promiscuousMode);
    }

    public function testCountersOverPhpIntMaxAreNumericStrings(): void
    {
        self::assertSame('18446744073709551615', $this->mib->ifEntry(10)->hcInOctets);
    }

    public function testValuesTheDeviceDoesNotHaveAreNull(): void
    {
        $if = $this->mib->ifEntry(1);

        self::assertNull($if->hcInOctets);
        self::assertNull($if->lastChange);
        self::assertNull($if->alias);
        self::assertNull($if->raw('alias'));
        self::assertNull($if->physAddress, 'An empty address is no address');
    }

    public function testAnEnumValueNotInTheMibIsNullButAvailableAsRaw(): void
    {
        $if = $this->mib->ifEntry(10);

        self::assertNull($if->type);
        self::assertSame(9999, $if->raw('type'));
    }

    public function testRawRejectsUnknownColumns(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->mib->ifEntry(1)->raw('nope');
    }

    public function testASingleRowIsOneRequestAndMatchesTheTable(): void
    {
        $transport = ReplayTransport::fromFile(__DIR__ . '/../../../fixtures/router01.txt');
        $row = new IfMib($transport)->ifEntry(2)->toArray();

        self::assertCount(1, $transport->queries);
        self::assertSame(2, $row['index']);
        self::assertEquals(iterator_to_array($this->mib->ifTable())[2]->toArray(), $row);
    }

    public function testARowWhichDoesNotExist(): void
    {
        $this->expectExceptionObject(new NoSuchRowException('IfEntry has no row with index 99'));
        $this->mib->ifEntry(99);
    }

    public function testATableIndexedByTwoIntegers(): void
    {
        $rows = [];
        foreach ($this->mib->ifStackTable() as $index => $row) {
            $rows[$index] = [$row->higherLayer, $row->lowerLayer];
        }

        self::assertSame(['0.2' => [0, 2], '2.10' => [2, 10]], $rows);
        self::assertSame(RowStatus::active, $this->mib->ifStackEntry(2, 10)->status);
    }

    public function testATableIndexedByAnAddress(): void
    {
        $address = new PhysAddress("\x00\x00\x5E\x00\x53\x01");

        foreach ([...$this->mib->ifRcvAddressTable()] as $row) {
            self::assertSame(2, $row->ifIndex);
            self::assertEquals($address, $row->address);
        }

        self::assertCount(1, $this->mib->ifRcvAddressTable());
        self::assertSame(IfRcvAddressType::volatile, $this->mib->ifRcvAddressEntry(2, $address)->type);
    }
}
