<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Status;
use Parley\Nagios\Text;
use Parley\Nagios\UsageException;
use Parley\Network\Duplex;
use Parley\Network\InterfaceCollection;
use Parley\Network\NetworkInterface;

final class Ports implements Check
{
    /** In seconds. How long a device can take for all of its ports to come up. */
    private const int STARTING = 600;

    /** What these are for is in their descriptions, such as Core: router2 */
    private const string MUST_BE_UP = 'core,transit,peering';

    public function description(): string
    {
        return 'Ports which have gone up or down, which should be up but are not, or which the device has disabled';
    }

    public function options(): array
    {
        return [
            new Option('must-be-up', 'TYPES', 'Critical for as long as one of these is down, unless it is shut down in the config. The type is '
                . 'what is before the colon in its description, such as Core: router2.', self::MUST_BE_UP),
            new Option('should-be-up', 'TYPES', 'Likewise, but a warning'),
            new Option('changed-within', 'SECONDS', 'Warning if one has gone up or down in the last this many. Use 0 to not check this.', '3600'),
            new Option('type', 'TYPES', 'Only interfaces of these types'),
            new Option('not-type', 'TYPES', 'Leave out interfaces of these types'),
            Option::interface(),
            Option::ignore('interfaces with a name or description'),
            new Option('all', null, 'Every kind of interface, such as VLANs, rather than only physical ports, and LAGs which should be up'),
        ];
    }

    public function run(Context $context): void
    {
        $options = $context->options;
        $window = $options->number('changed-within') ?? throw new UsageException('--changed-within needs a number');
        $should = $options->types('should-be-up');
        // what was asked for is before our default
        $must = $options->has('must-be-up') ? $options->types('must-be-up') : array_diff($options->types('must-be-up'), $should);
        $wanted = array_fill_keys($should, Status::Warning);
        $wanted = [...$wanted, ...array_fill_keys($must, Status::Critical)];

        $interfaces = self::interfaces($context, $wanted);
        if ($interfaces->isEmpty()) {
            $context->report->unknown('There are no interfaces to check');

            return;
        }

        // every port comes up when a device starts, and the uptime check is for that
        $uptime = $context->device->system->uptime;
        $settled = $uptime === null ? 0.0 : $context->now - $uptime + self::STARTING;
        $since = max($context->now - $window, $settled);

        $counts = ['up' => 0, 'down' => 0, 'shut down' => 0];
        foreach ($interfaces as $if) {
            $state = $if->isUp() ? 'up' : ($if->isEnabled() ? 'down' : 'shut down');
            $counts[$state]++;
            [$status, $why] = $state === 'down' ? self::whenDown($if, $wanted, $interfaces) : [null, ''];
            self::check($context, $if, $state, $since, $status, $why);
        }

        foreach ($counts as $state => $count) {
            $context->report->performance($state, $count);
            $context->report->summary("$count $state");
        }
    }

    /**
     * @param array<string, Status> $wanted
     */
    private static function interfaces(Context $context, array $wanted): InterfaceCollection
    {
        $options = $context->options;
        $all = $context->device->interfaces;
        if (!$options->has('all')) {
            $all = $all->filter(fn (NetworkInterface $if) => $if->isPhysical() || ($if->isLag() && isset($wanted[$if->description->type ?? ''])));
        }

        [$only, $except] = [$options->types('type'), $options->types('not-type')];
        if ($only !== [] || $except !== []) {
            $all = $all->filter(function (NetworkInterface $if) use ($only, $except): bool {
                // a port is often only described by the LAG that it is in
                $type = $if->description->type ?? $if->configuredLag->description->type ?? '';

                return ($only === [] || in_array($type, $only, true)) && !in_array($type, $except, true);
            });
        }

        return $context->interfaces($all);
    }

    /**
     * How bad it is that this is down, and anything to add to say why. Null is that it does not matter,
     * and OK is that there is nothing to add to what is said about its LAG.
     *
     * @param array<string, Status> $wanted
     * @return array{?Status, string}
     */
    private static function whenDown(NetworkInterface $if, array $wanted, InterfaceCollection $checked): array
    {
        $own = $wanted[$if->description->type ?? ''] ?? null;
        $lag = $if->configuredLag;
        if ($lag === null) {
            return [$own, ''];
        }

        $status = $own ?? $wanted[$lag->description->type ?? ''] ?? null;
        // with Extreme a LAG is also its first port, and so others can be up when that is not
        $isLagUp = $lag->isUp() || ($lag->isPhysical() && !$lag->members->up()->isEmpty());
        $isOther = $lag->ifIndex !== $if->ifIndex;
        if ($status === null) {
            return [null, ''];
        }
        if ($isLagUp) {
            return [Status::Warning, ', but ' . ($isOther ? Text::interface($lag) : 'the rest of its LAG') . ' is still up'];
        }

        // its LAG is there to say it for all of them, or is shut down on purpose
        $isSaid = isset($checked[$lag->ifIndex], $wanted[$lag->description->type ?? '']);

        return $isOther && ($isSaid || (!$lag->isPhysical() && !$lag->isEnabled())) ? [Status::Ok, ''] : [$status, ''];
    }

    /**
     * @param Status|null $whenDown If it is down and should not be
     */
    private static function check(Context $context, NetworkInterface $if, string $state, float $since, ?Status $whenDown, string $why): void
    {
        $name = Text::interface($if);
        $changed = $if->lastChange?->getTimestamp();
        $ago = $changed === null ? null : max(0, $context->now - $changed);
        $for = $ago === null ? '' : ' for ' . Text::duration($ago);
        $context->report->detail("$name: $state$for$why");

        if ($if->errorDisabledReason !== null) {
            $context->report->critical("$name: the device has disabled it due to $if->errorDisabledReason");
        } elseif ($whenDown !== null) {
            $context->report->add($whenDown, "$name: down$for$why");
        } elseif ($ago !== null && $changed > $since) {
            $context->report->warning("$name: went $state " . Text::duration($ago) . ' ago');
        }

        if ($state === 'up' && $if->duplex === Duplex::Half) {
            $context->report->warning("$name: half duplex");
        }
    }
}
