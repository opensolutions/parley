<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Text;
use Parley\Network\Processor;

final class Cpu implements Check
{
    public function description(): string
    {
        return 'How busy its processors are';
    }

    public function options(): array
    {
        return [
            Option::warning('Percentage', '75'),
            Option::critical('Percentage', '90'),
            Option::ignore('processors with a name'),
            new Option('each', null, 'Compare each core of a processor, rather than the average of them'),
        ];
    }

    public function run(Context $context): void
    {
        $ignore = $context->options->pattern('ignore');
        $processors = array_values(array_filter(
            $context->device->health->processors,
            fn (Processor $processor) => $ignore?->matches($processor->name) !== true,
        ));
        if ($processors === []) {
            $context->report->unknown('The device does not say how busy its processors are');

            return;
        }

        [$warning, $critical] = [$context->options->range('warning'), $context->options->range('critical')];

        // those with only a number are the cores of one, and it is normal for one of those to be busy. Others are parts of the device.
        $areCores = count($processors) > 1 && array_all($processors, fn (Processor $processor) => preg_match('/^Processor \d+$/', $processor->name) === 1);
        if ($areCores && !$context->options->has('each')) {
            $average = array_sum(array_map(fn (Processor $processor) => $processor->load, $processors)) / count($processors);
            $message = 'CPU is at ' . Text::number(round($average, 1)) . '%, over ' . count($processors) . ' cores';
            $context->report->measure('CPU', $average, '%', $warning, $critical, $message);
            $context->report->summary($message);

            return;
        }

        foreach ($processors as $processor) {
            $context->report->measure($processor->name, $processor->load, '%', $warning, $critical, "CPU $processor->name is at $processor->load%");
            $context->report->summary("$processor->name $processor->load%");
        }
    }
}
