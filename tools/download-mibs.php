<?php

/**
 * Downloads the MIBs which net-snmp does not include, for generate.php. The last four are only imported by the others.
 */

declare(strict_types=1);

const COMMIT = '87546d65181de84af6714c5c88408fa54f751083';
const MIBS = [
    'IEEE8023-LAG-MIB',
    'MAU-MIB',
    'IANA-MAU-MIB',
    'Q-BRIDGE-MIB',
    'P-BRIDGE-MIB',
    'RMON2-MIB',
    'TOKEN-RING-RMON-MIB',
];

is_dir(__DIR__ . '/.mibs') || mkdir(__DIR__ . '/.mibs');

foreach (MIBS as $mib) {
    $contents = file_get_contents('https://raw.githubusercontent.com/librenms/librenms/' . COMMIT . "/mibs/$mib");
    if ($contents === false) {
        exit(1);
    }
    // TOKEN-RING-RMON-MIB imports from very old MIBs, which these replaced
    $contents = preg_replace(
        ['/\bFROM\s+RFC1271-MIB\b/', '/\bFROM\s+RFC-1212\b/'],
        ['FROM RMON-MIB', 'FROM SNMPv2-SMI'],
        $contents,
    );
    file_put_contents(__DIR__ . "/.mibs/$mib", $contents);
    echo "$mib\n";
}
