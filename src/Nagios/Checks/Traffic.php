<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\CounterHistory;
use Parley\Nagios\Option;
use Parley\Nagios\Status;
use Parley\Nagios\Text;
use Parley\Network\InterfaceKind;

final class Traffic implements Check
{
    public function description(): string
    {
        return 'How busy ports and LAGs have been since the last time that this ran';
    }

    public function options(): array
    {
        return [
            Option::interface(),
            Option::ignore('interfaces with a name or description'),
            Option::warning('Percentage of its speed, in either direction', '75'),
            Option::critical('Percentage of its speed, in either direction', '90'),
        ];
    }

    public function run(Context $context): void
    {
        $interfaces = $context->interfaces($context->device->interfaces->ofKind(InterfaceKind::Physical, InterfaceKind::Lag)->up());
        if ($interfaces->isEmpty()) {
            $context->report->unknown('There are no interfaces which are up to check');

            return;
        }

        $changes = CounterHistory::since($context, $interfaces, false);
        if ($changes === null || $changes === []) {
            $context->report->summary('There is nothing to compare with yet');

            return;
        }

        $busiest = [-1.0, ''];
        foreach ($changes as [$if, $rates]) {
            $name = Text::interface($if);
            foreach (['in' => [$rates->inBps, $rates->inUtilisation], 'out' => [$rates->outBps, $rates->outUtilisation]] as $direction => [$bps, $percent]) {
                if ($bps === null) {
                    continue;
                }
                $context->report->performance("$if->name $direction", round($bps));
                $text = "$name: " . self::bits($bps) . " $direction" . ($percent === null ? '' : ', or ' . Text::number(round($percent, 1)) . '%');
                $context->report->detail($text);
                if ($percent === null) {
                    continue;
                }

                $context->report->add(Status::compare($percent, $context->options->range('warning'), $context->options->range('critical')), $text);
                if ($percent > $busiest[0]) {
                    $busiest = [$percent, $text];
                }
            }
        }

        $context->report->summary(Text::count(count($changes), 'interface') . ($busiest[1] === '' ? '' : ", and the busiest is $busiest[1]"));
    }

    /** For example: 2.5 Gbps */
    private static function bits(float $bps): string
    {
        foreach (['Gbps' => 1e9, 'Mbps' => 1e6, 'kbps' => 1e3] as $unit => $size) {
            if ($bps >= $size) {
                return Text::number(round($bps / $size, 1)) . " $unit";
            }
        }

        return round($bps) . ' bps';
    }
}
