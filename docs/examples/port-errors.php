<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/arista-7280cr3a.txt')->device();

// #region errors
$if = $switch->interface('Ethernet13/1');

echo "{$if->errorDetail?->fcs} with the wrong checksum\n";
echo "{$if->errorDetail?->symbol} with an invalid signal\n";
echo "{$if->errorDetail?->tooLong} too long\n";
echo "Duplex: {$if->duplex?->value}\n";
echo "Up or down {$if->statusChanges} times\n";
// #endregion errors

echo "\n";

// #region lacp
$lacp = $switch->interface('Ethernet1/1')->lacp;

echo $lacp?->isWorking() ? "Working\n" : "Not working\n";
echo "The other end is {$lacp?->partner}\n";
echo 'We ask for ', $lacp?->ours->isFast ? 'fast' : 'slow',
    ', and they ask for ', $lacp?->theirs->isFast ? 'fast' : 'slow', "\n";
// #endregion lacp

echo "\n";

// #region queues
foreach ($switch->interface('Ethernet19/1')->queues as $queue) {
    if ($queue->droppedPackets > 0) {
        echo "Queue {$queue->number} ({$queue->name}) dropped {$queue->droppedPackets} packets\n";
    }
}
// #endregion queues

echo "\n";

// #region tables
$tables = $switch->health->tables;
usort($tables, fn ($a, $b) => $b->percentUsed <=> $a->percentUsed);

foreach (array_slice($tables, 0, 3) as $table) {
    $feature = $table->feature ?? 'everything';
    echo "{$table->name} for {$feature}: {$table->percentUsed}% ",
        "({$table->used} used, {$table->free} free)\n";
}
// #endregion tables
