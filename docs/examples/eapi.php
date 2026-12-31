<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Eapi\Client;

$client = Client::replay(__DIR__ . '/../../tests/fixtures/eapi/arista-7280cr3a');
$switch = $client->device();

// #region device
echo "{$switch->platform->model}, EOS {$switch->platform->osVersion}\n";

$if = $switch->interface('Ethernet25/1');
echo "{$if->name} is {$if->media?->type}, from {$if->transceiver?->vendor}\n";

$members = $switch->interface('Port-Channel3')->members;
echo implode(', ', $members->pluck('name')), "\n";
// #endregion device

echo "\n";

// #region show
$output = $client->show('show version');

echo intdiv((int) $output['uptime'], 86400), " days\n";
// #endregion show
