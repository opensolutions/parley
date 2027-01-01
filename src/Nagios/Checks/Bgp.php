<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Status;
use Parley\Nagios\Text;
use Parley\Network\BgpPrefixes;
use Parley\Network\BgpSession;

final class Bgp implements Check
{
    public function description(): string
    {
        return 'BGP sessions which are down, and those close to their limit on prefixes';
    }

    public function options(): array
    {
        return [
            new Option('peer', 'REGEX', 'Only sessions with an address, AS, description or VRF which matches this. An AS is as in AS64500.'),
            Option::ignore('sessions with an address, AS, description or VRF'),
            Option::warning('How many sessions are down', '0'),
            Option::critical('How many sessions are down. It is always critical if all of them are.'),
            new Option('important', 'REGEX', 'Critical if any session which matches this is down, such as those for transit'),
            new Option('up-for', 'SECONDS', 'Warning if a session came up less than this long ago, as it was down before that'),
            new Option('min-prefixes', 'NUMBER', 'Warning if a session is up but has sent fewer than this, in all of its address families'),
            self::noAsNames(),
        ];
    }

    public static function noAsNames(): Option
    {
        return new Option('no-as-names', null, 'Do not use DNS to find whose each AS is');
    }

    public function run(Context $context): void
    {
        $report = $context->report;
        $bgp = $context->device->bgp;
        $sessions = $bgp === null ? [] : $bgp->sessions->filter(fn (BgpSession $session) => self::isWanted($context, $session));
        if (count($sessions) === 0) {
            $report->unknown($bgp === null ? 'The device does not say anything about BGP' : 'There are no BGP sessions to check');

            return;
        }

        $counts = ['up' => 0, 'down' => 0, 'shut down' => 0];
        $down = [];
        foreach ($sessions as $session) {
            if ($session->isDown()) {
                $down[] = $session;
                $counts['down']++;
            } elseif ($session->isEstablished()) {
                $counts['up']++;
                self::established($context, $session);
            } elseif ($session->isEnabled === false) {
                $counts['shut down']++;
                $report->detail(self::describe($context, $session) . ': shut down');
            }
        }

        $this->down($context, $down, $counts['up']);

        foreach ($counts as $state => $count) {
            [$warning, $critical] = $state === 'down' ? [$context->options->range('warning'), $context->options->range('critical')] : [null, null];
            $report->performance($state, $count, '', $warning, $critical);
        }
        $report->summary(Text::count($counts['up'], 'session') . ' up' . ($counts['shut down'] === 0 ? '' : " and {$counts['shut down']} shut down"));
    }

    /**
     * @param list<BgpSession> $down
     */
    private function down(Context $context, array $down, int $up): void
    {
        $count = count($down);
        $status = $count > 0 && $up === 0 ? Status::Critical : Status::compare($count, $context->options->range('warning'), $context->options->range('critical'));

        $important = $context->options->pattern('important');
        foreach ($down as $session) {
            $for = $session->stateFor === null || $session->stateFor === 0 ? '' : ' for ' . Text::duration($session->stateFor);
            $error = $session->lastError === null ? '' : ", and the last error was $session->lastError";
            $message = self::describe($context, $session) . ": {$session->state?->value}$for$error";

            $context->report->detail($message);
            $context->report->add($important?->matches(...self::texts($session)) === true ? Status::Critical : $status, "BGP with $message");
        }
    }

    private static function established(Context $context, BgpSession $session): void
    {
        $least = $context->options->number('min-prefixes');
        $recent = $context->options->number('up-for');
        $received = array_sum(array_map(fn (BgpPrefixes $prefixes) => $prefixes->received ?? $prefixes->accepted ?? 0, $session->prefixes));
        $for = $session->stateFor === null ? '' : ' for ' . Text::duration($session->stateFor);

        // names are only looked up for what will be seen
        $context->report->detail(self::who($session) . ": established$for, $received prefixes");
        if ($recent !== null && $session->stateFor !== null && $session->stateFor < $recent) {
            $context->report->warning('BGP with ' . self::describe($context, $session) . ': only came up ' . Text::duration($session->stateFor) . ' ago');
        }
        if ($least !== null && $session->prefixes !== [] && $received < $least) {
            $context->report->warning('BGP with ' . self::describe($context, $session) . ': only ' . Text::count((int) $received, 'prefix', 'prefixes'));
        }

        foreach ($session->prefixes as $family => $prefixes) {
            if ($prefixes->percentOfLimit !== null && $prefixes->percentOfLimit >= min(100, $prefixes->warnAt ?? 75)) {
                $context->report->add(
                    $prefixes->percentOfLimit >= 100 ? Status::Critical : Status::Warning,
                    'BGP with ' . self::describe($context, $session) . ': ' . Text::number($prefixes->percentOfLimit) . "% of its limit of $prefixes->limit $family prefixes",
                );
            }
        }
    }

    private static function isWanted(Context $context, BgpSession $session): bool
    {
        $only = $context->options->pattern('peer');

        return ($only === null || $only->matches(...self::texts($session)))
            && $context->options->pattern('ignore')?->matches(...self::texts($session)) !== true;
    }

    /**
     * @return list<string|null> What --peer and the others match
     */
    private static function texts(BgpSession $session): array
    {
        return [$session->address, $session->as === null ? null : "AS$session->as", $session->description, $session->instance];
    }

    /** For example: Example Networks (AS64500) at 192.0.2.1 */
    private static function describe(Context $context, BgpSession $session): string
    {
        return $context->options->has('no-as-names') ? self::who($session) : $context->asNames->describe($session->as) . self::where($session);
    }

    private static function who(BgpSession $session): string
    {
        return ($session->as === null ? 'unknown AS' : "AS$session->as") . self::where($session);
    }

    private static function where(BgpSession $session): string
    {
        $description = Text::clean($session->description ?? '');

        return " at $session->address" . ($session->instance === null ? '' : " in $session->instance") . ($description === '' ? '' : " [$description]");
    }
}
