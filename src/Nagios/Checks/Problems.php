<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Network\ProblemKind;

final class Problems implements Check
{
    public function description(): string
    {
        return 'Everything that Parley can see is wrong, in one service';
    }

    public function options(): array
    {
        return [
            Option::skip(self::kinds()),
            Option::ignore('problems with a description or interface'),
            Bgp::noAsNames(),
        ];
    }

    public function run(Context $context): void
    {
        $skip = $context->options->list('skip', self::kinds());
        $kinds = array_values(array_filter(ProblemKind::cases(), fn (ProblemKind $kind) => !in_array($kind->value, $skip, true)));
        if ($kinds === []) {
            $context->report->unknown('There is nothing left to check');

            return;
        }

        $context->problems(...$kinds);
        $context->report->summary('No problems found');
    }

    /**
     * @return list<string>
     */
    private static function kinds(): array
    {
        return array_column(ProblemKind::cases(), 'value');
    }
}
