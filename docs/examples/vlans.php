<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/network/edge1.txt')->device();

// #region vlans
foreach ($switch->vlans as $vlan) {
    echo "{$vlan->id} {$vlan->name}\n";
    echo '    tagged:   ', implode(', ', $vlan->tagged->pluck('name')), "\n";
    echo '    untagged: ', implode(', ', $vlan->untagged->pluck('name')), "\n";
}
// #endregion vlans

echo "\n";

// #region interface
$access = $switch->interface('Ethernet1');
echo "{$access->name} is in {$access->untaggedVlan?->name}\n";

$trunk = $switch->interface('Ethernet7');
echo "{$trunk->name} has ", implode(', ', array_keys($trunk->taggedVlans)), "\n";
// #endregion interface
