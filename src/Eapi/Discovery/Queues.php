<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Discovery;

use OpenSolutions\Parley\Network\Queue;

/**
 * The queues for what interfaces send
 *
 * @internal
 */
final class Queues
{
    /**
     * @param array<string, int> $names
     * @return array<int, list<Queue>> By ifIndex
     */
    public static function find(Commands $commands, array $names): array
    {
        $output = $commands->run('show interfaces counters queue');
        // some keep packets where they come in until there is room to send them, and so drop them there
        $waiting = $output['ingressVoqCounters']['interfaces'] ?? [];

        $found = [];
        foreach ($output['egressQueueCounters']['interfaces'] ?? [] as $name => $queues) {
            if (!isset($names[$name])) {
                continue;
            }
            foreach (['ucastQueues' => 'unicast', 'mcastQueues' => 'multicast'] as $key => $type) {
                foreach ($queues[$key]['trafficClasses'] ?? [] as $class => $counts) {
                    $sum = fn (string $count) => array_sum(array_column($counts['dropPrecedences'] ?? [], $count));
                    $dropped = $type === 'unicast' ? $waiting[$name]['trafficClasses'][$class] ?? [] : [];

                    $found[$names[$name]][] = new Queue(
                        // SNMP has one list of both
                        count($found[$names[$name]] ?? []),
                        $type,
                        $sum('enqueuedPackets'),
                        $sum('enqueuedBytes'),
                        $sum('droppedPackets') + ($dropped['droppedPackets'] ?? 0),
                        $sum('droppedBytes') + ($dropped['droppedBytes'] ?? 0),
                    );
                }
            }
        }

        return $found;
    }
}
