<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Snmp\Transport;

use Parley\Snmp\Exception\SnmpException;
use Parley\Snmp\Transport\ReplayTransport;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReplayTransportTest extends TestCase
{
    private ReplayTransport $transport;

    protected function setUp(): void
    {
        $this->transport = ReplayTransport::fromFile(__DIR__ . '/../../../fixtures/router01.txt');
    }

    /**
     * @return iterable<string, array{string, ?Value}>
     */
    public static function values(): iterable
    {
        yield 'hex over two lines' => ['1.3.6.1.2.1.1.1.0', new Value(ValueType::OctetString, 'Test router, v1')];
        yield 'quoted string' => ['1.3.6.1.2.1.31.1.1.1.1.10', new Value(ValueType::OctetString, 'a "quoted" name')];
        yield 'empty string' => ['1.3.6.1.2.1.2.2.1.6.1', new Value(ValueType::OctetString, '')];
        yield 'OID' => ['1.3.6.1.2.1.1.2.0', new Value(ValueType::ObjectIdentifier, '1.3.6.1.4.1.8072.3.2.10')];
        yield 'time ticks' => ['1.3.6.1.2.1.1.3.0', new Value(ValueType::TimeTicks, 123456)];
        yield 'integer' => ['1.3.6.1.2.1.2.1.0', new Value(ValueType::Integer, 3)];
        yield '32 bit counter' => ['1.3.6.1.2.1.2.2.1.10.2', new Value(ValueType::Unsigned, 4294967295)];
        yield 'gauge' => ['1.3.6.1.2.1.31.1.1.1.15.2', new Value(ValueType::Unsigned, 400000)];
        yield '64 bit counter' => ['1.3.6.1.2.1.31.1.1.1.6.10', new Value(ValueType::Counter64, '18446744073709551615')];
        yield 'IP address' => ['1.3.6.1.2.1.4.20.1.1.192.0.2.1', new Value(ValueType::IpAddress, '192.0.2.1')];
        yield 'float' => ['1.3.6.1.4.1.2021.10.1.6.1', new Value(ValueType::Float, 0.25)];
        yield 'no such object' => ['1.3.6.1.2.1.99.1.0', null];
        yield 'null' => ['1.3.6.1.4.1.2021.10.1.7.1', null];
    }

    #[DataProvider('values')]
    public function testValues(string $oid, ?Value $expected): void
    {
        self::assertEquals($expected === null ? [] : [$oid => $expected], $this->transport->get([$oid]));
    }

    /**
     * RouterOS has an ID with a new line in it, which snmpwalk ends with some of as text
     */
    public function testTextAfterBytesIsLeftOut(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'parley');
        try {
            file_put_contents($file, ".1.3.1.0 = Hex-STRING: 80 00 3A 8C 04 \nxyz pq\n.1.3.2.0 = INTEGER: 5\n");
            $transport = ReplayTransport::fromFile($file);

            self::assertSame(["\x80\x00\x3A\x8C\x04", 5], array_values(array_map(fn (Value $value) => $value->raw, $transport->walk('1.3'))));
        } finally {
            unlink($file);
        }
    }

    public function testWalkDoesNotIncludeSimilarOids(): void
    {
        // ifXTable's columns 15 and 16 also start with 1.3.6.1.2.1.31.1.1.1.1
        self::assertSame(
            ['1.3.6.1.2.1.31.1.1.1.1.1', '1.3.6.1.2.1.31.1.1.1.1.2', '1.3.6.1.2.1.31.1.1.1.1.10'],
            array_keys($this->transport->walk('1.3.6.1.2.1.31.1.1.1.1')),
        );
    }

    public function testWalkOfAnObjectItselfIsEmpty(): void
    {
        self::assertSame([], $this->transport->walk('1.3.6.1.2.1.2.1.0'));
    }

    public function testMissingFile(): void
    {
        $this->expectException(SnmpException::class);
        ReplayTransport::fromFile('/no/such/file');
    }

    public function testVlansAreInFilesBesideIt(): void
    {
        $directory = sys_get_temp_dir() . '/snmp' . bin2hex(random_bytes(4));
        mkdir($directory);
        $files = ['cisco.txt' => 1, 'cisco@10.txt' => 10, 'cisco2@20.txt' => 20];

        try {
            foreach ($files as $name => $value) {
                file_put_contents("$directory/$name", ".1.2.3 = INTEGER: $value\n");
            }
            $transport = ReplayTransport::fromFile("$directory/cisco.txt");

            self::assertSame(1, $transport->get(['1.2.3'])['1.2.3']->raw);
            self::assertSame(10, $transport->forVlan(10)->get(['1.2.3'])['1.2.3']->raw);
            self::assertSame([], $transport->forVlan(20)->get(['1.2.3']));
        } finally {
            array_map(fn (string $name) => unlink("$directory/$name"), array_keys($files));
            rmdir($directory);
        }
    }
}
