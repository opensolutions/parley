<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenSolutions\Parley\Network\InterfaceKind;
use OpenSolutions\Parley\Network\NetworkInterface;
use OpenSolutions\Parley\Snmp\Client;

$switch = Client::replay(__DIR__ . '/../../tests/fixtures/devices/juniper-ex4600.txt')->device();

// #region one
$if = $switch->interface('et-0/0/26');      // or its ifIndex, as an integer

echo $if->name, ' is ', $if->isUp() ? 'up' : 'down', "\n";
echo $if->speed, " Mbps, with an MTU of {$if->mtu}\n";
echo "Kind: {$if->kind->value}, ",
    "admin status: {$if->adminStatus?->value}\n";
// #endregion one

echo "\n";

// #region filter
$interfaces = $switch->interfaces;

echo count($interfaces), " interfaces\n";
echo count($interfaces->physical()), " physical, of which ";
echo count($interfaces->physical()->up()), " are up\n";
echo implode(', ', $interfaces->lags()->pluck('name')), " are LAGs\n";

// more than one kind
$ports = $interfaces->ofKind(InterfaceKind::Physical, InterfaceKind::Lag);

// or anything else
$fast = $interfaces->physical()
    ->filter(fn (NetworkInterface $if) => $if->speed >= 40_000);
echo implode(', ', $fast->pluck('name')), " are 40G or faster\n";
// #endregion filter

echo "\n";

// #region units
$unit = $switch->interface('ae1.0');

echo "{$unit->name} is part of {$unit->parent?->name}\n";
$units = $switch->interface('ae1')->subinterfaces;
echo implode(', ', $units->pluck('name')), "\n";
// #endregion units
