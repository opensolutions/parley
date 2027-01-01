<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Text;
use Parley\Network\ProblemKind;

final class Lags implements Check
{
    public function description(): string
    {
        return 'LAGs which are down, or have a port missing';
    }

    public function options(): array
    {
        return [
            Option::interface(),
            Option::ignore('LAGs and ports with a name or description'),
        ];
    }

    public function run(Context $context): void
    {
        $count = $unused = 0;
        foreach ($context->interfaces($context->device->lags->enabled()) as $lag) {
            $name = Text::interface($lag);
            $context->report->detail("$name: " . ($lag->isUp() ? 'up' : 'down') . ', with ' . (implode(', ', $lag->members->pluck('name')) ?: 'no ports'));

            // some switches come with a number of these, which are down as nothing is in them. If its ports have left it due to LACP, then
            // those are each a problem below.
            if (!$lag->isUp() && $lag->members->isEmpty() && Text::clean($lag->alias ?? '') === '') {
                $unused++;
                continue;
            }
            $count++;
            if (!$lag->isUp()) {
                $context->report->critical("$name: down");
            }
        }
        $context->problems(ProblemKind::Lag);

        if ($count === 0) {
            $context->report->unknown('There are no LAGs to check' . ($unused === 0 ? '' : ", as nothing is in any of the $unused that it has"));
        }
        $context->report->summary(Text::count($count, 'LAG') . ($unused === 0 ? '' : " and $unused which " . ($unused === 1 ? 'is' : 'are') . ' not used'));
    }
}
