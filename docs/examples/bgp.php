<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$router = Client::replay(__DIR__ . '/network/core1.txt')->device();

// #region sessions
echo "AS{$router->bgp?->as}\n";

foreach ($router->bgp->sessions ?? [] as $session) {
    echo "AS{$session->as} {$session->address}: {$session->state?->value}\n";
}
// #endregion sessions

echo "\n";

// #region down
foreach ($router->bgp->sessions ?? [] as $session) {
    if ($session->isEnabled && !$session->isEstablished()) {
        $hours = intdiv($session->stateFor ?? 0, 3600);
        echo "AS{$session->as} has been down for $hours hours: ",
            "{$session->lastError}\n";
    }
}
// #endregion down
