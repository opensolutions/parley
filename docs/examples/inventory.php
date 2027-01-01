<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use Parley\Network\InventoryKind;
use Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt')->device();

// #region all
foreach ($switch->inventory as $item) {
    if ($item->kind !== InventoryKind::Transceiver) {
        echo "{$item->kind->value}: {$item->model}, {$item->serialNumber}\n";
    }
}
// #endregion all

echo "\n";

// #region filter
$transceivers = $switch->inventory->ofKind(InventoryKind::Transceiver);
echo count($transceivers), " transceivers\n";

$item = $switch->inventory->withSerialNumber('SERIAL7');
echo "{$item?->model} is in {$item?->interface?->name}\n";
// #endregion filter
