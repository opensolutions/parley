<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt')->device();

// #region tree
$tree = $switch->spanningTree;

if ($tree === null) {
    exit("This does not use spanning tree\n");
}

echo "Using {$tree->protocol?->value}\n";
echo $tree->isRoot() ? 'This is the root' : "The root is by {$tree->rootPort?->name}", "\n";

foreach ($tree->instances as $instance) {
    foreach ($instance->ports as $port) {
        if ($port->interface->isUp()) {
            echo "{$port->interface->name}: ",
                "{$port->role?->value}, {$port->state?->value}\n";
        }
    }
}
// #endregion tree

echo "\n";

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/cisco.txt')->device();

// #region vlans
$instances = $switch->spanningTree->instances ?? [];

foreach ([1, 2, 144] as $vlan) {
    $tree = $instances[$vlan];

    echo "VLAN $vlan: ", $tree->isRoot
        ? 'this is the root'
        : "the root is {$tree->root}, by {$tree->rootPort?->name}", "\n";
}
// #endregion vlans
