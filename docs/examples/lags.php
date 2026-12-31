<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt')->device();

// #region example
foreach ($switch->lags as $lag) {
    echo "{$lag->name}: ", implode(', ', $lag->members->pluck('name')), "\n";
}

$if = $switch->interface('et-0/0/26');
echo "{$if->name} is in ", $if->lag?->name ?? 'no LAG', "\n";
// #endregion example
