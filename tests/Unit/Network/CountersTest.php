<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Network;

use OpenSolutions\Parley\Network\Counters;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CountersTest extends TestCase
{
    private const float STARTED = 1_700_000_000;
    private const float THEN = 1_800_000_000;

    public function testRates(): void
    {
        $then = new Counters(self::THEN, self::STARTED, 0, 1000, true, 1000, 0, 10, 5, 0, null, 0, null, 7, 0, 0, 100);
        $now = new Counters(self::THEN + 100, self::STARTED + 0.4, 0, 1000, true, 6_250_001_000, 1_250_000_000, 1010, 5, 200, null, 300, null, 17, 0, 0, 150);

        $rates = $now->since($then);
        self::assertSame(100.0, $rates?->seconds);
        self::assertSame([500_000_000.0, 100_000_000.0], [$rates->inBps, $rates->outBps]);
        self::assertSame([50.0, 10.0], [$rates->inUtilisation, $rates->outUtilisation]);
        self::assertSame([15.0, 0.0], [$rates->inPps, $rates->outPps], 'Unicast, multicast and broadcast');
        self::assertSame([0.1, 0.0, 0.0, 0.5], [$rates->inErrors, $rates->outErrors, $rates->inDiscards, $rates->outDiscards]);
    }

    public function testWhatIsNotCountedIsNull(): void
    {
        $rates = new Counters(self::THEN + 1)->since(new Counters(self::THEN));

        self::assertNotNull($rates);
        self::assertSame([null, null, null, null], [$rates->inBps, $rates->inUtilisation, $rates->inPps, $rates->inErrors]);

        // the speed of a VLAN, etc. can be zero
        $rates = new Counters(self::THEN + 1, speed: 0, inOctets: 100)->since(new Counters(self::THEN, speed: 0, inOctets: 0));
        self::assertSame([800.0, null], [$rates?->inBps, $rates?->inUtilisation]);
    }

    /**
     * A 32 bit counter starts again from zero after 4294967295
     */
    public function testWrapping(): void
    {
        $counters = fn (float $time, int $octets, int $errors, bool $is64Bit, ?int $speed = 10) => new Counters(
            $time,
            speed: $speed,
            is64Bit: $is64Bit,
            inOctets: $octets,
            inErrors: $errors,
        );

        $rates = $counters(self::THEN + 10, 704, 4, false)->since($counters(self::THEN, 4_294_967_000, 4_294_967_290, false));
        self::assertSame([800.0, 1.0], [$rates?->inBps, $rates?->inErrors]);

        // 64 bits do not, and so someone has cleared this. The number of errors is always in 32 bits.
        $rates = $counters(self::THEN + 10, 704, 4, true)->since($counters(self::THEN, 4_294_967_000, 4_294_967_290, true));
        self::assertSame([null, 1.0], [$rates?->inBps, $rates?->inErrors]);

        // these have been cleared too, as the increase would otherwise be a huge one
        $rates = $counters(self::THEN + 10, 0, 0, false)->since($counters(self::THEN, 1000, 10, false));
        self::assertSame([null, null], [$rates?->inBps, $rates?->inErrors]);

        // at 1 Gbps these can wrap every 34 seconds, and so there could be any number of them
        self::assertNotNull($counters(self::THEN + 30, 2000, 0, false, 1000)->since($counters(self::THEN, 1000, 0, false, 1000))?->inBps);
        self::assertNull($counters(self::THEN + 60, 2000, 0, false, 1000)->since($counters(self::THEN, 1000, 0, false, 1000))?->inBps);
    }

    /**
     * Those over PHP_INT_MAX are strings
     */
    public function testVeryLargeCounters(): void
    {
        $rates = new Counters(self::THEN + 1, inOctets: '9223372036904775807')->since(new Counters(self::THEN, inOctets: PHP_INT_MAX - 50_000_000));

        self::assertEqualsWithDelta(800_000_000, $rates?->inBps, 20_000);
    }

    #[TestWith([self::STARTED + 5, 0, 1.0, true])]
    #[TestWith([self::STARTED + 60, 0, 1.0, false], 'It has restarted')]
    #[TestWith([self::STARTED + 42_949_672.96, 0, 1.0, true], 'Its uptime has wrapped')]
    #[TestWith([self::STARTED, 99, 1.0, false], 'The interface has been reset')]
    #[TestWith([self::STARTED, 0, 0.0, false], 'The same time')]
    #[TestWith([self::STARTED, 0, -1.0, false], 'The wrong way around')]
    public function testWhetherTheyCanBeCompared(float $startedAt, int $resets, float $seconds, bool $expected): void
    {
        $then = new Counters(self::THEN, self::STARTED, 0, inOctets: 1);
        $now = new Counters(self::THEN + $seconds, $startedAt, $resets, inOctets: 2);

        self::assertSame($expected, $now->since($then) !== null);
    }

    public function testTheseCanBeKept(): void
    {
        $counters = new Counters(self::THEN + 0.25, self::STARTED, 3, 1000, false, 5, '18446744073709551615', inErrors: 1);

        self::assertEquals($counters, unserialize(serialize($counters)));
        self::assertEquals($counters, Counters::fromArray(json_decode((string) json_encode($counters), true)));
    }
}
