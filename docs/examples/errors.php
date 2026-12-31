<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Exception\NoSuchInterfaceException;
use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/cisco.txt')->device();

// #region missing
try {
    $switch->interface('Gi9/99');
} catch (NoSuchInterfaceException $e) {
    echo $e->getMessage(), "\n";
}

echo $switch->findInterface('Gi9/99')?->name ?? 'This one is null', "\n";
// #endregion missing
