<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\CounterHistory;
use Parley\Nagios\Option;
use Parley\Nagios\Status;
use Parley\Nagios\Text;
use Parley\Network\NetworkInterface;
use Parley\Network\Rates;

final class Errors implements Check
{
    private const array DETAIL = [
        'fcs' => 'FCS',
        'alignment' => 'alignment',
        'symbol' => 'symbol',
        'tooLong' => 'too long',
        'lateCollisions' => 'late collisions',
        'internalIn' => 'internal',
        'internalOut' => 'internal',
    ];

    public function description(): string
    {
        return 'Errors on ports since the last time that this ran';
    }

    public function options(): array
    {
        return [
            Option::interface(),
            Option::ignore('interfaces with a name or description'),
            Option::warning('Errors a minute, in either direction. 0 is any at all.', '0'),
            Option::critical('Errors a minute, in either direction', '100'),
            new Option('discards', null, 'Count packets that the device dropped too, which is usually as a port was too busy'),
        ];
    }

    public function run(Context $context): void
    {
        $interfaces = $context->interfaces($context->device->interfaces->physical());
        if ($interfaces->isEmpty()) {
            $context->report->unknown('There are no ports to check');

            return;
        }

        $changes = CounterHistory::since($context, $interfaces, true);
        if ($changes === null) {
            $context->report->summary('This is the first time, and so there is nothing to compare with yet');

            return;
        }

        $total = 0.0;
        $seconds = 0.0;
        foreach ($changes as [$if, $rates, $detail]) {
            $total += self::check($context, $if, $rates, $detail);
            $seconds = max($seconds, $rates->seconds);
        }
        $context->report->performance('errors', round($total, 2));

        if ($changes === []) {
            $context->report->summary('The ports have started counting again, and so there is nothing to compare with yet');
        } else {
            $context->report->summary(Text::count(count($changes), 'port') . ', with none in the last ' . Text::duration($seconds));
        }
    }

    /**
     * @param array<string, int|float> $detail
     * @return float Errors a minute
     */
    private static function check(Context $context, NetworkInterface $if, Rates $rates, array $detail): float
    {
        $kinds = ['errors received' => $rates->inErrors, 'errors sent' => $rates->outErrors];
        if ($context->options->has('discards')) {
            $kinds += ['dropped coming in' => $rates->inDiscards, 'dropped going out' => $rates->outDiscards];
        }

        $status = Status::Ok;
        $found = [];
        foreach (array_filter($kinds) as $what => $rate) {
            $minute = $rate * 60;
            $status = $status->worst(Status::compare($minute, $context->options->range('warning'), $context->options->range('critical')));
            $found[] = round($rate * $rates->seconds) . " $what";
        }

        if ($found !== []) {
            $why = array_map(fn (string $name, int|float $count) => self::DETAIL[$name] . " $count", array_keys($detail), $detail);
            $message = Text::interface($if) . ': ' . implode(', ', $found) . ' in ' . Text::duration($rates->seconds) . ($why === [] ? '' : ' (' . implode(', ', $why) . ')');
            $context->report->add($status, $message);
            $context->report->detail($message);
        }

        return array_sum(array_filter($kinds)) * 60;
    }
}
