<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Network\Capability;
use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/network/core1.txt')->device();

// #region example
foreach ($switch->interfaces as $if) {
    foreach ($if->neighbours as $neighbour) {
        $isSwitch = $neighbour->is(Capability::Bridge);

        echo "{$if->name} goes to {$neighbour->name} {$neighbour->port}, ",
            $isSwitch ? 'a switch' : 'not a switch', "\n";
    }
}
// #endregion example
