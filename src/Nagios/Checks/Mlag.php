<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Text;
use Parley\Network\ProblemKind;

final class Mlag implements Check
{
    public function description(): string
    {
        return 'MLAG, or Cisco\'s vPC: the other switch, the link to it, and LAGs which are only up on one of them';
    }

    public function options(): array
    {
        return [Option::ignore('problems with a description or interface')];
    }

    public function run(Context $context): void
    {
        $mlag = $context->device->mlag;
        if ($mlag === null) {
            $context->report->unknown('The device does not say that it has MLAG. Arista only does with eAPI.');

            return;
        }

        $context->problems(ProblemKind::Mlag);
        $context->report->summary(($mlag->domain === null ? '' : "Domain $mlag->domain, with ") . Text::count(count($mlag->interfaces), 'LAG'));
    }
}
