<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Text;
use Parley\Nagios\UsageException;

/**
 * What SNMP has for this starts again from zero after 497 days, which looks the same as a restart. Parley allows for that if the device has
 * the time in another way. If it does not, we can still tell from what it was the last time.
 */
final class Uptime implements Check
{
    private const float WRAP = 2 ** 32 / 100;

    /** In seconds. How wrong our guess can be, given that it takes time to answer and that clocks drift. */
    private const int TOLERANCE = 600;

    public function description(): string
    {
        return 'Whether it has restarted recently';
    }

    public function options(): array
    {
        return [
            new Option('restarted-within', 'SECONDS', 'Critical if it has restarted in the last this many. This needs to be longer than between checks.', '3600'),
        ];
    }

    public function run(Context $context): void
    {
        $window = $context->options->number('restarted-within') ?? throw new UsageException('--restarted-within needs a number');
        $uptime = $context->device->system->uptime;
        if ($uptime === null) {
            $context->report->unknown('The device does not say how long it has been up');

            return;
        }

        $uptime = self::withoutWraps($uptime, $context);
        $context->remember(['uptime' => $uptime, 'time' => $context->now]);

        $text = Text::duration($uptime);
        $context->report->performance('uptime', $uptime, 's');
        $context->report->summary("Up for $text");
        if ($uptime < $window) {
            $context->report->critical("Restarted $text ago");
        }
    }

    private static function withoutWraps(int $uptime, Context $context): int
    {
        $last = $context->recall();
        if (!is_numeric($last['uptime'] ?? null) || !is_numeric($last['time'] ?? null)) {
            return $uptime;
        }

        // what it should be now, if it has not restarted
        $expected = $last['uptime'] + $context->now - $last['time'];
        $wraps = (int) round(($expected - $uptime) / self::WRAP);

        return $wraps > 0 && abs($uptime + $wraps * self::WRAP - $expected) < self::TOLERANCE ? (int) round($uptime + $wraps * self::WRAP) : $uptime;
    }
}
