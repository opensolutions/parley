<?php

declare(strict_types=1);

namespace Parley\Nagios;

use Parley\Network\Counters;
use Parley\Network\ErrorDetail;
use Parley\Network\InterfaceCollection;
use Parley\Network\NetworkInterface;
use Parley\Network\Rates;

/**
 * What interfaces have counted since the last time that this same check ran
 *
 * @internal
 */
final class CounterHistory
{
    /** In seconds. An average over more than a day says little. */
    private const int OLDEST = 86400;

    /**
     * Reads what was kept, and keeps what there is now for the next time
     *
     * @return list<array{NetworkInterface, Rates, array<string, int|float>}>|null Each interface which can be compared, its rates, and by how
     *                                                       much each part of its ErrorDetail has increased. Null if there was nothing kept.
     */
    public static function since(Context $context, InterfaceCollection $interfaces, bool $withDetail): ?array
    {
        $before = $context->recall();
        $now = [];
        foreach ($interfaces as $if) {
            if ($if->name !== null) {
                // not by ifIndex, as that can change when a device restarts
                $now[$if->name] = ['counters' => $if->counters, 'errors' => $withDetail ? $if->errorDetail : null];
            }
        }
        $context->remember(['time' => $context->now, 'interfaces' => $now]);

        if ($before === null || $context->now - ($before['time'] ?? 0) > self::OLDEST) {
            return null;
        }

        $found = [];
        foreach ($interfaces as $if) {
            $then = $before['interfaces'][$if->name ?? ''] ?? null;
            $rates = is_array($then['counters'] ?? null) ? $now[$if->name]['counters']->since(Counters::fromArray($then['counters'])) : null;
            if ($rates !== null) {
                $found[] = [$if, $rates, self::increases($then['errors'] ?? null, $now[$if->name]['errors'])];
            }
        }

        return $found;
    }

    /**
     * @param array<string, mixed>|null $before
     * @return array<string, int|float> Only those which have increased
     */
    private static function increases(?array $before, ?ErrorDetail $now): array
    {
        $increases = [];
        foreach ($now === null || $before === null ? [] : get_object_vars($now) as $name => $count) {
            $increase = $count === null || !is_numeric($before[$name] ?? null) ? 0 : $count - $before[$name];
            if ($increase > 0) {
                $increases[$name] = $increase;
            }
        }

        return $increases;
    }
}
