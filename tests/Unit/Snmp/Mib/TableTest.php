<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Mib;

use OpenSolutions\Parley\Exception\TimeoutException;
use OpenSolutions\Parley\Snmp\Mib\IfMib;
use OpenSolutions\Parley\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Snmp\Transport\Transport;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

final class TableTest extends TestCase
{
    private const string IF_INDEX = '1.3.6.1.2.1.2.2.1.1';
    private const string IF_NAME = '1.3.6.1.2.1.31.1.1.1.1';

    private ReplayTransport $transport;

    protected function setUp(): void
    {
        $this->transport = ReplayTransport::fromFile(__DIR__ . '/../../../fixtures/router01.txt');
    }

    public function testNothingIsRequestedUntilTheTableIsUsed(): void
    {
        new IfMib($this->transport)->ifTable();

        self::assertSame([], $this->transport->queries);
    }

    public function testOnlyTheColumnsUsedAreRequestedAndOnlyOnce(): void
    {
        $interfaces = new IfMib($this->transport)->ifTable();

        for ($i = 0; $i < 2; $i++) {
            foreach ($interfaces as $if) {
                self::assertNotNull($if->name);
            }
        }

        self::assertSame(['walk ' . self::IF_INDEX, 'walk ' . self::IF_NAME], $this->transport->queries);
    }

    public function testANewTableRequestsNewValues(): void
    {
        $mib = new IfMib($this->transport);

        self::assertCount(3, $mib->ifTable());
        self::assertCount(3, $mib->ifTable());
        self::assertCount(2, $this->transport->queries);
    }

    public function testATableTheDeviceDoesNotHaveIsEmpty(): void
    {
        $table = new IfMib(new ReplayTransport([]))->ifTable();

        self::assertCount(0, $table);
        self::assertSame([], iterator_to_array($table));
    }

    public function testAnIndexWhichIsNotReturnedAsAColumn(): void
    {
        $transport = new ReplayTransport(['1.3.6.1.2.1.2.2.1.2.7' => new Value(ValueType::OctetString, 'eth0')]);
        $rows = iterator_to_array(new IfMib($transport)->ifTable());

        self::assertSame([7], array_keys($rows));
        self::assertSame('eth0', $rows[7]->descr);
        self::assertSame(['walk ' . self::IF_INDEX, 'walk 1.3.6.1.2.1.2.2.1.2'], $transport->queries);
    }

    /**
     * A device can leave out any column. The next table's OID starts with the same digits.
     */
    public function testRowsWithoutTheirFirstColumns(): void
    {
        $name = IfEntry::COLUMNS['mtu'];
        $table = new IfMib(new ReplayTransport([
            "$name.10" => new Value(ValueType::Integer, 1500),
            "$name.9" => new Value(ValueType::Integer, 9000),
        ]))->ifTable();

        self::assertSame([9 => 9000, 10 => 1500], array_map(fn (IfEntry $if) => $if->mtu, iterator_to_array($table)));
        self::assertCount(2, $table);
    }

    public function testAFailedRequestIsNotRememberedAsAnEmptyColumn(): void
    {
        $transport = new class implements Transport {
            private bool $failed = false;

            public function get(array $oids): array
            {
                return [];
            }

            public function walk(string $oid): array
            {
                if (!$this->failed) {
                    $this->failed = true;
                    throw new TimeoutException();
                }

                return ["$oid.1" => new Value(ValueType::Integer, 1)];
            }

            public function set(array $values): void
            {
            }
        };

        $table = new IfMib($transport)->ifTable();

        try {
            count($table);
            self::fail('Expected a timeout');
        } catch (TimeoutException) {
        }

        self::assertCount(1, $table);
    }
}
