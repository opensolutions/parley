<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Nagios;

use Parley\Nagios\Range;
use Parley\Nagios\Report;
use Parley\Nagios\Status;
use Parley\Nagios\Text;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ReportTest extends TestCase
{
    public function testNothingIsWrong(): void
    {
        $report = new Report();
        $report->summary('2 fans');
        $report->summary('1 temperature');
        $report->measure('Inlet', 41.5, '', Range::parse('50'), null, 'Inlet is at 41.5 C');

        self::assertSame("OK: 2 fans, 1 temperature | 'Inlet'=41.5;50", $report->result()->output);
        self::assertSame(Status::Ok, $report->result()->status);
        self::assertSame("OK: 2 fans, 1 temperature | 'Inlet'=41.5;50\nInlet is at 41.5 C", $report->result(isVerbose: true)->output);
        self::assertSame('OK: 2 fans, 1 temperature', $report->result(hasPerformance: false)->output);
    }

    public function testTheWorstIsFirst(): void
    {
        $report = new Report();
        $report->summary('2 fans');
        $report->unknown('Cannot tell');
        $report->warning('Warm');
        $report->critical('Failed');
        $report->warning('Loud');

        self::assertSame("CRITICAL: Failed; Warm; Loud; Cannot tell\nCRITICAL: Failed\nWARNING: Warm\nWARNING: Loud\nUNKNOWN: Cannot tell", $report->result()->output);
        self::assertSame(Status::Critical, $report->result()->status);

        $capped = $report->result(most: Status::Warning);
        self::assertSame(Status::Warning, $capped->status);
        self::assertStringStartsWith('WARNING: Warm; Failed; Loud', $capped->output);
        self::assertStringNotContainsString('CRITICAL', $capped->output);
    }

    public function testOnlyAFewAreOnTheFirstLine(): void
    {
        $report = new Report();
        foreach (range(1, 8) as $i) {
            $report->warning("Port $i");
        }
        $lines = explode("\n", $report->result()->output);

        self::assertSame('WARNING: Port 1; Port 2; Port 3; Port 4; Port 5; and 3 more', $lines[0]);
        self::assertCount(9, $lines);
    }

    /**
     * Anyone who can set a description, or send LLDP, can choose what is in it
     */
    public function testWhatDevicesSayCannotChangeTheFormat(): void
    {
        $report = new Report();
        $report->critical("et1 (a|b\n'x'=1)\x07: down");
        $report->performance("it's = \n|", 1);

        self::assertSame("CRITICAL: et1 (a/b 'x'=1) : down | 'its   /'=1", $report->result()->output);
        self::assertSame('caf? x', Text::clean("caf\xE9 x"));
        self::assertSame('café', Text::clean('café'));
    }

    public function testFitsInWhatNagiosReads(): void
    {
        $report = new Report();
        foreach (range(1, 500) as $i) {
            $report->warning(str_repeat('x', 50) . $i);
            $report->performance("port number $i", $i);
        }
        $output = $report->result()->output;
        [$first, $second] = explode("\n", $output);

        self::assertLessThan(8192, strlen($output));
        self::assertMatchesRegularExpression("/ \\| ('port number \\d+'=\\d+ ?)+$/", $first, 'Only whole values');
        self::assertStringStartsWith('WARNING: x', $second);
        self::assertMatchesRegularExpression('/\n\.\.\. and \d+ more lines$/', $output);
    }

    #[TestWith([0, '0 seconds'])]
    #[TestWith([1, '1 second'])]
    #[TestWith([75, '1 minute 15 seconds'])]
    #[TestWith([7200, '2 hours'])]
    #[TestWith([90061, '1 day 1 hour'])]
    #[TestWith([86700, '1 day'])]
    public function testDurations(float $seconds, string $expected): void
    {
        self::assertSame($expected, Text::duration($seconds));
    }

    public function testNumbers(): void
    {
        self::assertSame(['0', '2', '2.5', '0.033', '-3.21', '100', '1000000000'], array_map(Text::number(...), [0, 2, 2.5, 0.0333, -3.214, 100, 1e9]));
    }
}
