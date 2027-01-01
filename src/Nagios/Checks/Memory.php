<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Text;

final class Memory implements Check
{
    public function description(): string
    {
        return 'How much of its memory is used';
    }

    public function options(): array
    {
        return [
            Option::warning('Percentage', '75'),
            Option::critical('Percentage', '90'),
            Option::ignore('memory with a name'),
        ];
    }

    public function run(Context $context): void
    {
        $ignore = $context->options->pattern('ignore');
        $found = false;
        foreach ($context->device->health->memory as $memory) {
            if ($ignore?->matches($memory->name) === true) {
                continue;
            }
            $found = true;
            $percent = Text::number($memory->percentUsed) . '%';
            $context->report->measure($memory->name, $memory->percentUsed, '%', $context->options->range('warning'), $context->options->range('critical'), "$percent of memory is used: $memory->name");
            $context->report->summary("$memory->name $percent");
        }

        if (!$found) {
            $context->report->unknown('The device does not say how much of its memory is used');
        }
    }
}
