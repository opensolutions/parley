<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/cisco.txt')->device();

// #region example
$system = $switch->system;
echo "Name:    {$system->name}\n";
echo 'Up for:  ', intdiv($system->uptime ?? 0, 86400), " days\n";

$platform = $switch->platform;
echo "Vendor:  {$platform->vendor}\n";
echo "Model:   {$platform->model}\n";
echo "OS:      {$platform->os} {$platform->osVersion}\n";
echo "Built:   {$platform->osDate?->format('j F Y')}\n";
// #endregion example
