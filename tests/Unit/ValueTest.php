<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit;

use OpenSolutions\Snmp\Value;
use OpenSolutions\Snmp\ValueType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ValueTest extends TestCase
{
    #[TestWith(['0', 0])]
    #[TestWith(['-5', -5])]
    #[TestWith(['9223372036854775807', PHP_INT_MAX])]
    #[TestWith(['9223372036854775808', '9223372036854775808'])]
    #[TestWith(['18446744073709551615', '18446744073709551615'])]
    public function testIntegersWhichAreTooBigForPhpAreKeptAsStrings(string $digits, int|string $expected): void
    {
        self::assertSame($expected, Value::integer(ValueType::Counter64, $digits)->raw);
    }
}
