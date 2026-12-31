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

    /**
     * These are from real devices
     *
     * @param array{?float, ?float, ?float, ?float} $limits
     * @param array{?float, ?float, ?float, ?float} $expected
     */
    #[TestWith([[0, 0, 0, 0], [null, null, null, null]])]
    #[TestWith([[-3276.8, -3276.8, -3276.8, -3276.8], [null, null, null, null]])]
    #[TestWith([[-3276.8, -3276.8, -3276.8, 91], [-3276.8, null, null, 91.0]], 'The alarms are real')]
    #[TestWith([[7, 0, 0, 13], [null, null, null, null]], 'All of these are nonsense')]
    #[TestWith([[-14, -14, 2, 2], [-14.0, -14.0, 2.0, 2.0]], 'The same for both is fine')]
    #[TestWith([[null, null, 60, 70], [null, null, 60.0, 70.0]])]
    public function testLimitsWhichContradictEachOtherAreIgnored(array $limits, array $expected): void
    {
        $reading = new Reading(35, 'C', ...$limits);

        self::assertSame($expected, [$reading->lowAlarm, $reading->lowWarning, $reading->highWarning, $reading->highAlarm]);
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
