<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use Parley\Nagios\Application;

// this is only to have the output for the documentation, which has the commands themselves
$check = function (string $recording, string ...$arguments): void {
    $state = sys_get_temp_dir() . '/parley-docs-' . getmypid();
    $options = ['--replay=' . __DIR__ . "/../../$recording", "--state-dir=$state", '--no-as-names'];
    echo new Application()->run([...$arguments, ...array_slice($options, 0, in_array($arguments[0], ['bgp', 'problems'], true) ? 3 : 2)])->output, "\n";
    array_map(unlink(...), glob("$state/*") ?: []);
    is_dir($state) && rmdir($state);
};
$switch = 'tests/fixtures/devices/juniper-ex4600.txt';
$arista = 'tests/fixtures/devices/arista-7280cr3a.txt';
$router = 'docs/examples/network/core1.txt';

// #region first
$check($arista, 'hardware', '--no-perfdata');
// #endregion first

echo "\n";

// #region problems
$check($router, 'problems');
// #endregion problems

echo "\n";

// #region disk
$check($switch, 'disk', '--ignore=^/(config|var/|altconfig|user|tmp)');
// #endregion disk

echo "\n";

// #region optics
$check($switch, 'optics', '--interface=^xe-0/0/23$');
// #endregion optics

echo "\n";

// #region routing
$check($router, 'routing', '--skip=ospf,isis,bfd', '--expect=vrrp:2', '--no-perfdata');
// #endregion routing

echo "\n";

// #region memory
$check($switch, 'memory');
// #endregion memory
