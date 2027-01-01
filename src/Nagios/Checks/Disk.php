<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Text;

final class Disk implements Check
{
    public function description(): string
    {
        return 'How full each of its filesystems is';
    }

    public function options(): array
    {
        return [
            Option::warning('Percentage', '90'),
            Option::critical('Percentage', '95'),
            Option::ignore('filesystems with a name'),
        ];
    }

    public function run(Context $context): void
    {
        $ignore = $context->options->pattern('ignore');
        $found = false;
        foreach ($context->device->health->disks as $disk) {
            if ($ignore?->matches($disk->name) === true) {
                continue;
            }
            $found = true;
            $percent = Text::number($disk->percentUsed) . '%';
            $context->report->measure($disk->name, $disk->percentUsed, '%', $context->options->range('warning'), $context->options->range('critical'), "The disk $disk->name is $percent full");
            $context->report->summary("$disk->name $percent");
        }

        if (!$found) {
            $context->report->unknown('The device does not say how full its filesystems are');
        }
    }
}
