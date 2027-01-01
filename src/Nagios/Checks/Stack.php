<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Text;
use Parley\Network\ProblemKind;

final class Stack implements Check
{
    public function description(): string
    {
        return 'The switches in a stack: a Virtual Chassis or StackWise';
    }

    public function options(): array
    {
        return [
            Option::expect(['members'], 'members:3. A switch which is lost may not be listed at all, so use this'),
            Option::ignore('problems with a description'),
        ];
    }

    public function run(Context $context): void
    {
        $stack = $context->device->stack;
        // a switch on its own is not a stack, which is also how it looks if it has lost all of the others
        $count = $stack === null ? 1 : count($stack->members);
        $context->expect(['members' => [$count, 'switches in the stack']]);
        $context->problems(ProblemKind::Stack);

        foreach ($stack->members ?? [] as $member) {
            $context->report->detail("Member $member->id: " . implode(', ', array_filter([$member->role?->value, $member->status, $member->model, $member->serialNumber])));
        }
        if ($stack === null && $context->options->get('expect') === null) {
            $context->report->unknown('This is not a stack, or the device does not say that it is');
        }
        $context->report->performance('members', $count);
        $context->report->summary(Text::count($count, 'switch', 'switches'));
    }
}
