<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Network\Capability;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\Neighbour;
use OpenSolutions\Parley\Network\Topology;
use OpenSolutions\Parley\Snmp\Client;

$core = Client::replay(__DIR__ . '/network/core1.txt')->device();
$connect = static fn (Neighbour $neighbour): ?Device
    => Client::replay(__DIR__ . '/network/' . strtok($neighbour->name ?? '', '.') . '.txt')->device();

// #region discover
$network = Topology::discover(
    $core,
    fn (Neighbour $neighbour) => $neighbour->is(Capability::Bridge)
        ? $connect($neighbour)
        : null,
);

echo 'Asked: ', implode(', ', array_keys($network->devices)), "\n";

foreach ($network->links as $link) {
    echo "{$link->from->device->name} {$link->from->name} - ";
    echo $link->to === null
        ? "{$link->neighbour->name} {$link->neighbour->port} (not asked)\n"
        : "{$link->to->device->name} {$link->to->name}\n";
}
// #endregion discover

echo "\n";

// #region graph
echo "graph LR\n";

foreach ($network->links as $link) {
    $to = $link->to?->device->name
        ?? strtok($link->neighbour->name ?? 'unknown', '.');

    echo "    {$link->from->device->name} ---|{$link->from->name}| $to\n";
}
// #endregion graph
