<?php

/**
 * Lists a device's physical interfaces and LAGs which are up:
 *
 *     php examples/interfaces.php <host> <community>
 *
 * or uses a recording, for which the SNMP extension is not needed:
 *
 *     php examples/interfaces.php tests/fixtures/devices/juniper-ex4600.txt
 */

declare(strict_types=1);

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Mib\IfMib\IfOperStatus;

require __DIR__ . '/../vendor/autoload.php';

$client = match ($argc) {
    2 => Client::replay($argv[1]),
    3 => Client::v2c($argv[1], $argv[2]),
    default => exit("Usage: php {$argv[0]} <host> <community> | <recording>\n"),
};
$switch = $client->device();

echo "$switch->name\n\n";

foreach ($switch->interfaces() as $if) {
    if ($if->operStatus !== IfOperStatus::up || !($if->isPhysical() || $if->isLag())) {
        continue;
    }

    printf("%-18s %6d Mbps  %-14s", $if->name, $if->speed, $if->media?->type ?? '-');

    if ($if->isLag()) {
        echo '  members: ', implode(', ', array_map(fn ($member) => $member->name, $if->members));
    } elseif ($if->lag !== null) {
        echo "  in {$if->lag->name}";
    }

    foreach ($if->transceiver->lanes ?? [] as $lane) {
        echo "  rx $lane->rxPower";
    }

    echo "\n";
}
