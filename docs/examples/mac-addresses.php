<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Network\Capability;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\MacTableEntry;
use OpenSolutions\Parley\Network\NetworkInterface;
use OpenSolutions\Parley\Snmp\Client;

$recording = static fn (string $name): Device => Client::replay(__DIR__ . "/network/$name.txt")->device();
$switch = $recording('edge1');

// #region all
foreach ($switch->macTable as $entry) {
    echo "{$entry->macAddress} is on {$entry->interface?->name} ",
        "in VLAN {$entry->vlan}\n";
}
// #endregion all

echo "\n";

// #region narrower
$peering = $switch->macTableFor(10);        // or $switch->vlans[10]->macTable
$port = $switch->interface('Ethernet1')->macTable;

echo count($peering), " in VLAN 10\n";
echo count($port), " on Ethernet1: {$port[0]->macAddress}\n";
// #endregion narrower

echo "\n";

$switches = [$recording('core1'), $recording('edge1'), $recording('edge2')];

// #region find
// another switch is on this port, and so what we are looking for is beyond it
$isUplink = fn (NetworkInterface $if): bool => array_any(
    [$if, ...$if->members->all()],
    fn (NetworkInterface $port) => array_any(
        $port->neighbours,
        fn ($neighbour) => $neighbour->is(Capability::Bridge),
    ),
);

$find = function (string $macAddress) use ($switches, $isUplink): ?MacTableEntry {
    foreach ($switches as $switch) {
        foreach ($switch->macTableFor(10) as $entry) {
            if ($entry->macAddress === $macAddress
                && $entry->interface !== null
                && !$isUplink($entry->interface)) {
                return $entry;
            }
        }
    }

    return null;
};

$port = $find('02:00:00:00:00:53')?->interface;
echo "{$port?->device->name} {$port?->name}: {$port?->alias}\n";
// #endregion find

echo "\n";

// #region several
foreach ($switch->interfaces->physical()->up() as $if) {
    if (!$isUplink($if)) {
        $addresses = array_unique(array_column($if->macTable, 'macAddress'));
        echo "{$if->alias}: ", implode(', ', $addresses), "\n";
    }
}
// #endregion several
