<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$client = Client::replay(__DIR__ . '/../../tests/fixtures/devices/cisco.txt');
$switch = $client->device();

// #region names
// was $host->useIface()->names(), which is names by ifIndex
$names = $switch->interfaces->map(fn ($if) => $if->name);

echo $names[$switch->interface('Gi0/1')->ifIndex], "\n";
// #endregion names

// #region numbers
$ifIndex = $switch->interface('Gi0/1')->ifIndex;

$row = $client->mibs()->ifMib()->ifEntry($ifIndex);

echo $row->operStatus?->value, "\n";        // 1 is up
// #endregion numbers
