<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Status;
use Parley\Nagios\Text;
use Parley\Network\HardwarePart;
use Parley\Network\HardwareStatus;
use Parley\Network\Reading;
use Parley\Network\ReadingStatus;
use Parley\Network\Severity;
use Parley\Network\Temperature;

final class Hardware implements Check
{
    private const array KINDS = ['fans', 'power', 'temperature', 'alarms'];

    public function description(): string
    {
        return 'Fans, power supplies, temperatures, and any alarms that the device has raised itself';
    }

    public function options(): array
    {
        return [
            Option::skip(self::KINDS),
            Option::ignore('fans, power supplies and temperatures with a name'),
            Option::expect(['fans', 'power'], 'power:2'),
            Option::warning('For temperatures in C. Those with limits of their own use them, and also this if you give it.', '~:75'),
            Option::critical('For temperatures in C. Those with limits of their own use them, and also this if you give it.', '~:90'),
        ];
    }

    public function run(Context $context): void
    {
        $options = $context->options;
        $health = $context->device->health;
        $skip = $options->list('skip', self::KINDS);
        $ignore = $options->pattern('ignore');
        $wanted = fn (string $kind, array $all): array => in_array($kind, $skip, true)
            ? []
            : array_values(array_filter($all, fn (HardwarePart|Temperature $part) => $ignore?->matches($part->name) !== true));

        $fans = $wanted('fans', $health->fans);
        $supplies = $wanted('power', $health->powerSupplies);
        $temperatures = $wanted('temperature', $health->temperatures);

        $working = self::parts($context, $fans, 'fan', 'fans');
        $powered = self::parts($context, $supplies, 'power supply', 'power supplies');
        $context->expect(['fans' => [$working, 'working fans'], 'power' => [$powered, 'working power supplies']]);

        foreach ($temperatures as $temperature) {
            self::temperature($context, $temperature->name, $temperature->reading);
        }
        if ($temperatures !== []) {
            $context->report->summary(Text::count(count($temperatures), 'temperature'));
        }

        foreach (in_array('alarms', $skip, true) ? [] : $health->alarms as $alarm) {
            $since = $alarm->since === null ? '' : ' for ' . Text::duration($context->now - $alarm->since->getTimestamp());
            $context->report->add(
                Status::of($alarm->severity),
                'The device has a ' . ($alarm->severity === Severity::Critical ? 'major' : 'minor') . " alarm$since",
            );
        }

        if ([...$fans, ...$supplies, ...$temperatures] === [] && array_diff(['fans', 'power', 'temperature'], $skip) !== []) {
            $context->report->unknown('The device does not say anything about its fans, power supplies or temperatures');
        }
    }

    /**
     * @param list<HardwarePart> $parts
     * @return int How many are working, or are there but do not say
     */
    private static function parts(Context $context, array $parts, string $one, string $many): int
    {
        $working = 0;
        $others = [];
        foreach ($parts as $part) {
            $state = $part->status->value ?? 'does not say if it is working';
            $context->report->detail("$part->name: $state" . ($part->speed === null ? '' : ", $part->speed RPM"));
            if ($part->speed !== null) {
                $context->report->performance($part->name, $part->speed);
            }

            match ($part->status) {
                HardwareStatus::Failed => $context->report->critical("$part->name: $state"),
                HardwareStatus::Warning => $context->report->warning("$part->name: $state"),
                default => null,
            };
            // one which is off or is not there can be on purpose, and so is only a problem if there are then too few
            if (in_array($part->status, [HardwareStatus::Off, HardwareStatus::Absent], true)) {
                $others[] = $state;
            } elseif ($part->status !== HardwareStatus::Failed) {
                $working++;
            }
        }

        if ($parts !== []) {
            $counts = array_map(fn (int $count, string $state) => "$count $state", array_count_values($others), array_keys(array_count_values($others)));
            $context->report->summary(Text::count($working, $one, $many) . ($counts === [] ? '' : ' (and ' . implode(', ', $counts) . ')'));
        }

        return $working;
    }

    private static function temperature(Context $context, string $name, Reading $reading): void
    {
        $text = Text::number(round($reading->value, 1)) . ' C';
        // the defaults are only for when the device has no limits
        $range = fn (string $option) => $reading->status === null || $context->options->has($option) ? $context->options->range($option) : null;
        $status = $context->report->measure(
            $name,
            $reading->value,
            '',
            $range('warning'),
            $range('critical'),
            "$name is at $text",
        );

        // the device's own limits, unless it is already in the list
        if ($status === Status::Ok && in_array($reading->status, [ReadingStatus::Warning, ReadingStatus::Alarm], true)) {
            $context->report->add(
                $reading->status === ReadingStatus::Alarm ? Status::Critical : Status::Warning,
                "$name is at $text, which is outside of its limits",
            );
        }
    }
}
