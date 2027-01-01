<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Text;

final class Tables implements Check
{
    public function description(): string
    {
        return 'How full the tables in its chips are, for routes, MAC addresses, access lists, etc. Arista only.';
    }

    public function options(): array
    {
        return [
            Option::warning('Percentage', '75'),
            Option::critical('Percentage', '90'),
            Option::ignore('tables with a name'),
        ];
    }

    public function run(Context $context): void
    {
        $ignore = $context->options->pattern('ignore');
        $fullest = null;
        $count = 0;
        foreach ($context->device->health->tables as $table) {
            $name = implode(' ', array_filter([$table->name, $table->feature, $table->part]));
            if ($ignore?->matches($name) === true) {
                continue;
            }
            $count++;
            $context->report->measure($name, $table->percentUsed, '%', $context->options->range('warning'), $context->options->range('critical'), "The table $name is " . Text::number($table->percentUsed) . '% full');
            if ($table->percentUsed > ($fullest[0] ?? -1)) {
                $fullest = [$table->percentUsed, $name];
            }
        }

        if ($fullest === null) {
            $context->report->unknown('The device does not say how full its tables are');
        } else {
            $context->report->summary(Text::count($count, 'table') . ", and the fullest is $fullest[1] at " . Text::number($fullest[0]) . '%');
        }
    }
}
