<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Type;

use OpenSolutions\Parley\Snmp\Type\PhysAddress;
use PHPUnit\Framework\TestCase;

final class PhysAddressTest extends TestCase
{
    public function testEveryOctetIsTwoLowerCaseDigits(): void
    {
        self::assertSame('00:00:5e:00:53:0a', (string) new PhysAddress("\x00\x00\x5E\x00\x53\x0A"));
    }

    public function testJson(): void
    {
        // raw bytes are not valid in JSON
        self::assertSame('"ff:00:5e:00:53:0a"', json_encode(new PhysAddress("\xFF\x00\x5E\x00\x53\x0A")));
    }
}
