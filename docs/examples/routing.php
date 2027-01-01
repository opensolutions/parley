<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use Parley\Snmp\Client;

$router = Client::replay(__DIR__ . '/network/core1.txt')->device();

// #region ospf
foreach ($router->ospf->neighbours ?? [] as $neighbour) {
    echo "{$neighbour->routerId} on {$neighbour->interface?->name}: ",
        "{$neighbour->state?->value}\n";
}

$down = $router->ospf?->neighbours->down();
echo count($down ?? []), " down\n";
// #endregion ospf

echo "\n";

// #region bfd
echo count($router->bfdSessions), " sessions\n";

foreach ($router->bfdSessions->down() as $session) {
    echo "{$session->address} is down: {$session->reason}\n";
}
// #endregion bfd

echo "\n";

// #region vrrp
foreach ($router->virtualRouters as $vrrp) {
    echo "{$vrrp->protocol} {$vrrp->id} on {$vrrp->interface?->name}: ",
        "{$vrrp->state?->value} for ", implode(', ', $vrrp->addresses), "\n";
}
// #endregion vrrp

echo "\n";

// #region routes
$routes = $router->routeCount;
echo "{$routes?->total} routes: ",
    "{$routes?->ipv4} are IPv4 and {$routes?->ipv6} are IPv6\n";
// #endregion routes
