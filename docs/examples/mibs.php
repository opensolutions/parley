<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$client = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt');

// #region table
$ifMib = $client->mibs()->ifMib();

foreach ($ifMib->ifTable() as $ifIndex => $row) {
    if ($row->highSpeed >= 80_000) {
        echo "$ifIndex: {$row->name}, ",
            "{$row->type?->name}, {$row->operStatus?->name}\n";
    }
}
// #endregion table

echo "\n";

// #region single
echo $client->mibs()->snmpv2Mib()->sysObjectID(), "\n";
echo $client->engine()->boots, " restarts of the SNMP agent\n";
// #endregion single

echo "\n";

// #region raw
$oid = '1.3.6.1.2.1.1.2.0';     // without a leading dot
$value = $client->transport->get([$oid])[$oid] ?? null;

echo $value?->type->name, ': ', $value?->raw, "\n";
// #endregion raw
