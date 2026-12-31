<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt')->device();

// #region example
$platform = $switch->platform;
echo "{$platform->vendor} {$platform->model}, {$platform->os} {$platform->osVersion}\n\n";

foreach ($switch->interfaces->lags()->up() as $if) {
    echo "{$if->name}: {$if->speed} Mbps\n";

    foreach ($if->members as $port) {
        echo "    {$port->name}, {$port->media?->type}\n";
    }
}
// #endregion example
