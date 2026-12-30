<?php

/**
 * Lists a device's interfaces which are up:
 *
 *     php examples/interfaces.php <host> <community>
 *
 * or uses a recording, for which the SNMP extension is not needed:
 *
 *     snmpwalk -v2c -c <community> -m '' -Onx <host> .1.3.6.1.2.1 > recordings/router01.txt
 *     php examples/interfaces.php recordings/router01.txt
 */

declare(strict_types=1);

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Mib\IfMib\IfOperStatus;

require __DIR__ . '/../vendor/autoload.php';

$router01 = match ($argc) {
    2 => Client::replay($argv[1]),
    3 => Client::v2c($argv[1], $argv[2]),
    default => exit("Usage: php {$argv[0]} <host> <community> | <recording>\n"),
};

echo "{$router01->ifMib()->ifNumber()} interfaces, of which these are up:\n\n";

foreach ($router01->ifMib()->interfaces() as $if) {
    if ($if->operStatus === IfOperStatus::up) {
        printf(
            "%4d  %-12s %-20s %6d Mbps  %-17s  in: %s\n",
            $if->index,
            $if->name,
            $if->type?->name ?? "unknown ({$if->raw('type')})",
            $if->highSpeed,
            $if->physAddress ?? '-',
            $if->hcInOctets,
        );
    }
}
