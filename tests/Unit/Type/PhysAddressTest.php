<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit\Type;

use OpenSolutions\Snmp\Type\PhysAddress;
use PHPUnit\Framework\TestCase;

final class PhysAddressTest extends TestCase
{
    public function testEveryOctetIsTwoLowerCaseDigits(): void
    {
        self::assertSame('00:00:5e:00:53:0a', (string) new PhysAddress("\x00\x00\x5E\x00\x53\x0A"));
    }
}
