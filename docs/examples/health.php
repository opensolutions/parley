<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt')->device();

// #region all
$health = $switch->health;

foreach ($health->temperatures as $temperature) {
    echo "{$temperature->name}: {$temperature->reading}\n";
}
foreach ([...$health->fans, ...$health->powerSupplies] as $part) {
    echo "{$part->name}: {$part->status?->value}\n";
}
foreach ($health->processors as $processor) {
    echo "{$processor->name}: {$processor->load}%\n";
}
foreach ($health->memory as $memory) {
    echo "{$memory->name}: {$memory->percentUsed}% used\n";
}
// #endregion all

echo "\n";

// #region problems
foreach ($health->problems() as $part) {
    echo "{$part->name}: {$part->status?->value}\n";
}

echo count($health->problems()), " problems\n";
// #endregion problems

echo "\n";

// #region disks
foreach ($health->disks as $disk) {
    if ($disk->percentUsed >= 10) {
        echo "{$disk->name}: {$disk->percentUsed}% full\n";
    }
}
// #endregion disks
