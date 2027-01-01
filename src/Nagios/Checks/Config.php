<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Text;
use Parley\Nagios\UsageException;

final class Config implements Check
{
    public function description(): string
    {
        return 'Whether its config has been changed but not saved, and so would be lost if it restarted';
    }

    public function options(): array
    {
        return [
            new Option('unsaved-for', 'SECONDS', 'Warning if it has not been saved this long after it changed, so as to not alert while someone is working', '3600'),
        ];
    }

    public function run(Context $context): void
    {
        $window = $context->options->number('unsaved-for') ?? throw new UsageException('--unsaved-for needs a number');
        $change = $context->device->lastConfigChange;
        if ($change?->isSaved === null) {
            $context->report->unknown('The device does not say if its config has been saved');

            return;
        }

        $ago = $change->time === null ? null : $context->now - $change->time->getTimestamp();
        $when = ($ago === null ? '' : ' ' . Text::duration($ago) . ' ago') . ($change->user === null ? '' : " by $change->user");
        $context->report->summary("The config is saved, and last changed$when");
        if (!$change->isSaved && ($ago === null || $ago >= $window)) {
            $context->report->warning("The config was changed$when, and has not been saved");
        }
    }
}
