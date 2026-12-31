<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Mib;

use OpenSolutions\Parley\Snmp\Exception\SnmpException;
use OpenSolutions\Parley\Snmp\Mib\Index;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class IndexTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, list<int|string>, string}>
     */
    public static function indexes(): iterable
    {
        yield 'integer' => [['int'], [12], '12'];
        yield 'two integers' => [['int', 'int'], [0, 7], '0.7'];
        yield 'string preceded by its length' => [['string', 'int'], ['ab', 5], '2.97.98.5'];
        yield 'empty string' => [['int', 'string'], [1, ''], '1.0'];
        yield 'binary string' => [['string'], ["\x00\xFF"], '2.0.255'];
        yield 'fixed length string' => [['string:6', 'int'], ["\x00\x00\x5E\x00\x53\x01", 3], '0.0.94.0.83.1.3'];
        yield 'implied length string' => [['int', 'string:implied'], [1, 'abc'], '1.97.98.99'];
        yield 'IP address' => [['ip', 'int'], ['192.0.2.1', 4], '192.0.2.1.4'];
        yield 'IPv4 or IPv6 address' => [['int', 'inet', 'int'], [1, "\xC0\x00\x02\x01", 9], '1.4.192.0.2.1.9'];
        yield 'OID preceded by its length' => [['oid', 'int'], ['1.3.6', 9], '3.1.3.6.9'];
        yield 'implied length OID' => [['oid:implied'], ['1.3.6'], '1.3.6'];
    }

    /**
     * @param list<string> $types
     * @param list<int|string> $parts
     */
    #[DataProvider('indexes')]
    public function testDecode(array $types, array $parts, string $index): void
    {
        self::assertSame($parts, Index::decode($types, $index));
    }

    /**
     * @param list<string> $types
     * @param list<int|string> $parts
     */
    #[DataProvider('indexes')]
    public function testEncode(array $types, array $parts, string $index): void
    {
        self::assertSame($index, Index::encode($types, $parts));
    }

    /**
     * @param list<string> $types
     */
    #[TestWith([['int', 'int'], '1'])]
    #[TestWith([['string'], '5.97.98'])]
    #[TestWith([['ip'], '192.0.2'])]
    #[TestWith([['string:6'], '0.0.94'])]
    public function testAnIndexWhichIsTooShortIsRejected(array $types, string $index): void
    {
        $this->expectException(SnmpException::class);
        Index::decode($types, $index);
    }
}
