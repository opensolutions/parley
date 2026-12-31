<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Network\ProblemKind;
use OpenSolutions\Parley\Network\Severity;
use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt')->device();

// #region all
foreach ($switch->problems() as $problem) {
    echo "[{$problem->severity->value}] {$problem->description}\n";
}
// #endregion all

echo "\n";

// #region filter
$critical = array_filter(
    $switch->problems(),
    fn ($problem) => $problem->severity === Severity::Critical,
);
echo count($critical), " are critical\n";

foreach ($switch->problems() as $problem) {
    if ($problem->kind === ProblemKind::Transceiver) {
        echo "Check the light on {$problem->interface?->name}\n";
    }
}
// #endregion filter
