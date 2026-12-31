<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Network\ReadingStatus;
use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt')->device();

// #region lanes
$if = $switch->interface('et-0/0/26');

echo "{$if->media?->type}, {$if->transceiver?->temperature}\n";

foreach ($if->transceiver->lanes ?? [] as $lane) {
    echo "Lane {$lane->number}: received {$lane->rxPower}, ",
        "sent {$lane->txPower}, {$lane->rxPower?->status?->value}\n";
}
// #endregion lanes

echo "\n";

// #region problems
foreach ($switch->interfaces->physical()->up() as $if) {
    foreach ($if->transceiver->lanes ?? [] as $lane) {
        $rx = $lane->rxPower;

        if (in_array($rx?->status, [null, ReadingStatus::Ok], true)) {
            continue;
        }

        echo "{$if->name}: {$rx} is outside ",
            "{$rx->lowWarning} to {$rx->highWarning} {$rx->unit}\n";
    }
}
// #endregion problems
