<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Network;

use OpenSolutions\Parley\Network\Reading;
use OpenSolutions\Parley\Network\ReadingStatus;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ReadingTest extends TestCase
{
    #[TestWith([-3.0, ReadingStatus::Ok])]
    #[TestWith([-10.0, ReadingStatus::Warning])]
    #[TestWith([-14.0, ReadingStatus::Alarm])]
    #[TestWith([-40.0, ReadingStatus::Alarm])]
    #[TestWith([0.5, ReadingStatus::Warning])]
    #[TestWith([2.0, ReadingStatus::Alarm])]
    public function testStatus(float $value, ReadingStatus $expected): void
    {
        self::assertSame($expected, new Reading($value, 'dBm', -14, -10, 0.5, 2)->status);
    }

    public function testStatusIsUnknownWithoutLimits(): void
    {
        self::assertNull(new Reading(-3.0, 'dBm')->status);
        self::assertSame(ReadingStatus::Alarm, new Reading(-30.0, 'dBm', lowAlarm: -14)->status, 'Just some of them');
    }

    #[TestWith([1.0, 0.0])]
    #[TestWith([0.5, -3.01])]
    #[TestWith([2.0, 3.01])]
    #[TestWith([0.0004, -33.98])]
    #[TestWith([0.0, Reading::NO_LIGHT])]
    #[TestWith([0.0000001, Reading::NO_LIGHT])]
    public function testMilliwattsToDbm(float $milliwatts, float $dbm): void
    {
        self::assertSame($dbm, Reading::dbm($milliwatts));
    }

    public function testString(): void
    {
        self::assertSame('-3.21 dBm', (string) new Reading(-3.2099, 'dBm'));
    }
}
