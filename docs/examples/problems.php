<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use Parley\Network\ProblemKind;
use Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt')->device();

// #region all
foreach ($switch->problems() as $problem) {
    echo "[{$problem->severity->value}] {$problem->description}\n";
}
// #endregion all

echo "\n";

// #region filter
$problems = $switch->problems();

echo "Critical: ", count($problems->critical()), "\n";

foreach ($problems->ofKind(ProblemKind::Transceiver) as $problem) {
    echo "Check the light on {$problem->interface?->name}\n";
}
// #endregion filter
