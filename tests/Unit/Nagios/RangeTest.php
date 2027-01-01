<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Nagios;

use Parley\Nagios\Range;
use Parley\Nagios\Status;
use Parley\Nagios\UsageException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RangeTest extends TestCase
{
    /**
     * @param list<float> $alerts
     * @param list<float> $fine
     */
    #[TestWith(['10', [-1, 10.1, 11], [0, 5, 10]])]
    #[TestWith(['10:', [-5, 9.9], [10, 1000]])]
    #[TestWith(['~:10', [10.1], [-1000, 10]])]
    #[TestWith(['10:20', [9, 21], [10, 15, 20]])]
    #[TestWith(['@10:20', [10, 15, 20], [9, 21]])]
    #[TestWith(['-14:', [-14.1, -40], [-14, 0]])]
    #[TestWith(['-14:-1', [-15, 0], [-14, -1]])]
    #[TestWith(['0', [1, 0.1], [0]])]
    #[TestWith(['0.5', [0.6], [0.5]])]
    public function testRanges(string $text, array $alerts, array $fine): void
    {
        $range = Range::parse($text);

        foreach ($alerts as $value) {
            self::assertTrue($range->alertsFor($value), "$value with $text");
        }
        foreach ($fine as $value) {
            self::assertFalse($range->alertsFor($value), "$value with $text");
        }
        self::assertSame($text, (string) $range);
    }

    #[TestWith([''])]
    #[TestWith([':'])]
    #[TestWith(['@'])]
    #[TestWith(['ten'])]
    #[TestWith(['20:10'])]
    #[TestWith(['80%'])]
    #[TestWith(['80,90'])]
    public function testNotARange(string $text): void
    {
        $this->expectException(UsageException::class);
        Range::parse($text);
    }

    public function testStatuses(): void
    {
        [$warning, $critical] = [Range::parse('80'), Range::parse('90')];

        self::assertSame(Status::Ok, Status::compare(80, $warning, $critical));
        self::assertSame(Status::Warning, Status::compare(81, $warning, $critical));
        self::assertSame(Status::Critical, Status::compare(91, $warning, $critical));
        self::assertSame(Status::Ok, Status::compare(91, null, null));

        // what is known to be wrong matters more than what could not be found out
        self::assertSame(Status::Critical, Status::Unknown->worst(Status::Critical));
        self::assertSame(Status::Warning, Status::Warning->worst(Status::Unknown));
        self::assertSame(Status::Unknown, Status::Ok->worst(Status::Unknown));
        self::assertSame([0, 1, 2, 3], [Status::Ok->value, Status::Warning->value, Status::Critical->value, Status::Unknown->value]);
    }
}
