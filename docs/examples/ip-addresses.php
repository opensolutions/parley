<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$router = Client::replay(__DIR__ . '/network/core1.txt')->device();

// #region addresses
foreach ($router->interfaces as $if) {
    foreach ($if->ipAddresses as $ip) {
        echo "{$if->name}: $ip, or just {$ip->address}\n";
    }
}
// #endregion addresses

echo "\n";

// #region arp
foreach ($router->arpTable as $entry) {
    echo "{$entry->ipAddress} is {$entry->macAddress} on {$entry->interface?->name}\n";
}
// #endregion arp
