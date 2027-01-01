<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Exception\AuthenticationException;
use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Network\ProblemKind;

/**
 * Most devices forget a neighbour soon after it is lost, and there is then nothing wrong to see. So this can only tell you of that if it
 * knows how many there should be.
 */
final class Routing implements Check
{
    private const array NAMES = ['ospf', 'isis', 'bfd', 'vrrp'];

    public function description(): string
    {
        return 'OSPF, IS-IS, BFD, and VRRP or HSRP. For BGP, use bgp.';
    }

    public function options(): array
    {
        return [
            Option::skip(self::NAMES),
            Option::ignore('problems with a description or interface'),
            Option::expect(self::NAMES, 'ospf:2,bfd:4. With vrrp, it is how many this router is active for'),
        ];
    }

    public function run(Context $context): void
    {
        $skip = $context->options->list('skip', self::NAMES);
        $device = $context->device;

        // [how many are up, how many there are, what they are, the kind of problem]
        $find = [
            'ospf' => fn () => [count($device->ospf?->neighbours->up() ?? []), count($device->ospf->neighbours ?? []), 'OSPF neighbours', ProblemKind::Ospf],
            'isis' => fn () => [count($device->isis?->adjacencies->up() ?? []), count($device->isis->adjacencies ?? []), 'IS-IS neighbours', ProblemKind::Isis],
            'bfd' => fn () => [count($device->bfdSessions->up()), count($device->bfdSessions), 'BFD sessions', ProblemKind::Bfd],
            'vrrp' => fn () => [count($device->virtualRouters->active()), count($device->virtualRouters), 'active virtual routers', ProblemKind::VirtualRouter],
        ];

        $found = $kinds = [];
        $total = 0;
        foreach (array_diff_key($find, array_flip($skip)) as $name => $count) {
            try {
                [$up, $all, $what, $kind] = $count();
            } catch (AuthenticationException $e) {
                // Arista wants more rights for VRRP than for the others. It only matters if someone is relying on it.
                if (isset($context->options->counts('expect', self::NAMES)[$name])) {
                    throw $e;
                }
                continue;
            }
            $found[$name] = [$up, $what];
            $kinds[] = $kind;
            $total += $all;
            if ($all > 0) {
                $context->report->performance($name, $up);
                $context->report->summary("$up of $all $what" . ($name === 'vrrp' ? '' : ' up'));
            }
        }

        $expected = $context->options->counts('expect', self::NAMES);
        $context->expect($found);
        if ($kinds !== []) {
            $context->problems(...$kinds);
        }
        if ($total === 0 && $expected === []) {
            $context->report->unknown('The device does not say that it has any of these: ' . implode(', ', array_diff(self::NAMES, $skip)));
        }
    }
}
