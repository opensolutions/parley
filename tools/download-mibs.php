<?php

/**
 * Downloads the MIBs which net-snmp does not include, for generate.php. Some are only imported by the others.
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
    'extreme/EXTREME-PORT-MIB',
    'extreme/EXTREME-BASE-MIB',
    'ENTITY-MIB',
    'ENTITY-SENSOR-MIB',
    'IANA-ENTITY-MIB',
    'UUID-TC-MIB',
    'arista/ARISTA-ENTITY-SENSOR-MIB',
    'arista/ARISTA-SMI-MIB',
    'cisco/CISCO-ENTITY-SENSOR-MIB',
    'cisco/CISCO-SMI',
    'juniper/JUNIPER-MIB',
    'juniper/JUNIPER-SMI',
    'juniper/junos/JUNIPER-DOM-MIB',
];

is_dir(__DIR__ . '/.mibs') || mkdir(__DIR__ . '/.mibs');

foreach (MIBS as $mib) {
    $contents = file_get_contents('https://raw.githubusercontent.com/librenms/librenms/' . COMMIT . "/mibs/$mib");
    if ($contents === false) {
        exit(1);
    }
    // some import from very old MIBs, which these replaced
    $contents = preg_replace(
        ['/\bFROM\s+RFC1271-MIB\b/', '/\bFROM\s+RFC-1212\b/', '/\bDisplayString\s+FROM\s+RFC1213-MIB\b/'],
        ['FROM RMON-MIB', 'FROM SNMPv2-SMI', 'DisplayString FROM SNMPv2-TC'],
        $contents,
    );
    // two tables, which we do not generate, use this from another large MIB
    $contents = preg_replace(['/\bextremeVlanIfIndex\s+FROM\s+EXTREME-VLAN-MIB\b/', '/, extremeVlanIfIndex\b/'], '', $contents);
    // and these use one small thing from another MIB: an object in a notification, and a type
    $contents = preg_replace(
        ['/\bentStateAlarm\s+FROM\s+ENTITY-STATE-MIB\b/', '/,\s*entStateAlarm\b|\bentStateAlarm\s*,/', '/\bEntPhysicalIndexOrZero\s+FROM\s+CISCO-TC\b/', '/\bEntPhysicalIndexOrZero\b/'],
        ['', '', '', 'Integer32'],
        $contents,
    );
    file_put_contents(__DIR__ . '/.mibs/' . basename($mib), $contents);
    echo "$mib\n";
}
