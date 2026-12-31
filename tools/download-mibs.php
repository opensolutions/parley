<?php

/**
 * Downloads the MIBs which net-snmp does not include, for generate.php. Some are only imported by the others.
 *
 * These are not there. Download them from https://www.arista.com/en/support/product-documentation/arista-snmp-mibs into .mibs:
 * ARISTA-CONFIG-MAN-MIB, ARISTA-HARDWARE-UTILIZATION-MIB and ARISTA-QUEUE-MIB
 *
 * To get just some of those here, give their names. For example: cisco/CISCO-VTP-MIB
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
    'ENTITY-STATE-MIB',
    'IANA-ENTITY-MIB',
    'UUID-TC-MIB',
    'arista/ARISTA-ENTITY-SENSOR-MIB',
    'arista/ARISTA-SMI-MIB',
    'cisco/CISCO-ENTITY-SENSOR-MIB',
    'cisco/CISCO-SMI',
    'juniper/JUNIPER-MIB',
    'juniper/JUNIPER-SMI',
    'juniper/junos/JUNIPER-DOM-MIB',
    'LLDP-MIB',
    'BGP4-MIB',
    'arista/ARISTA-BGP4V2-MIB',
    'arista/ARISTA-BGP4V2-TC-MIB',
    'cisco/CISCO-BGP4-MIB',
    'cisco/CISCO-CDP-MIB',
    'cisco/CISCO-MEMORY-POOL-MIB',
    'cisco/CISCO-ENHANCED-MEMPOOL-MIB',
    'cisco/CISCO-ENVMON-MIB',
    'cisco/CISCO-ENTITY-FRU-CONTROL-MIB',
    'cisco/CISCO-PAGP-MIB',
    'cisco/CISCO-PROCESS-MIB',
    'cisco/CISCO-STP-EXTENSIONS-MIB',
    'cisco/CISCO-TC',
    'cisco/CISCO-VLAN-MEMBERSHIP-MIB',
    'cisco/CISCO-VTP-MIB',
    'extreme/EXTREME-FDB-MIB',
    'extreme/EXTREME-SOFTWARE-MONITOR-MIB',
    'extreme/EXTREME-SYSTEM-MIB',
    'extreme/EXTREME-VLAN-MIB',
    'juniper/junos/BGP4-V2-MIB-JUNIPER',
    'juniper/junos/JUNIPER-EX-SMI',
    'juniper/junos/JUNIPER-EXPERIMENT-MIB',
    'juniper/junos/JUNIPER-L2ALD-MIB',
    'juniper/junos/JUNIPER-VLAN-MIB',
    'nokia/TIMETRA-BGP-MIB',
    'nokia/TIMETRA-CHASSIS-MIB',
    'nokia/TIMETRA-FILTER-MIB',
    'nokia/TIMETRA-GLOBAL-MIB',
    'nokia/TIMETRA-LLDP-MIB',
    'nokia/TIMETRA-LOG-MIB',
    'nokia/TIMETRA-PORT-MIB',
    'nokia/TIMETRA-QOS-MIB',
    'nokia/TIMETRA-SAP-MIB',
    'nokia/TIMETRA-SERV-MIB',
    'nokia/TIMETRA-SYSTEM-MIB',
    'nokia/TIMETRA-TC-MIB',
    'nokia/TIMETRA-VRTR-MIB',
    'RSTP-MIB',
    'huawei/HUAWEI-BGP-VPN-MIB',
    'huawei/HUAWEI-ENTITY-EXTENT-MIB',
    'huawei/HUAWEI-L2IF-MIB',
    'huawei/HUAWEI-L2MAM-MIB',
    'huawei/HUAWEI-L2VLAN-MIB',
    'huawei/HUAWEI-MIB',
    'ATM-TC-MIB',
    'brocade/FOUNDRY-SN-AGENT-MIB',
    'brocade/FOUNDRY-SN-ROOT-MIB',
    'EtherLike-MIB',
    'arista/ARISTA-IF-MIB',
    'cisco/CISCO-CONFIG-MAN-MIB',
    'cisco/CISCO-ERR-DISABLE-MIB',
    'cisco/CISCO-PRIVATE-VLAN-MIB',
    'juniper/junos/JUNIPER-ALARM-MIB',
    'juniper/junos/JUNIPER-CFGMGMT-MIB',
    'juniper/junos/JUNIPER-COS-MIB',
    'IEEE8021-PAE-MIB',
];

is_dir(__DIR__ . '/.mibs') || mkdir(__DIR__ . '/.mibs');

foreach (array_slice($argv, 1) ?: MIBS as $mib) {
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
        ['/\bentStateAlarm\s+FROM\s+ENTITY-STATE-MIB\b/', $mib === 'ENTITY-STATE-MIB' ? '/(?!)/' : '/,\s*entStateAlarm\b|\bentStateAlarm\s*,/', '/\bEntPhysicalIndexOrZero\s+FROM\s+CISCO-TC\b/', '/\bEntPhysicalIndexOrZero\b/'],
        ['', '', '', 'Integer32'],
        $contents,
    );
    $contents = preg_replace(['/\bPercent\s+FROM\s+CISCO-QOS-PIB-MIB\b/', '/\bPercent\b/'], ['', 'Integer32'], $contents);
    if ($mib === 'extreme/EXTREME-SYSTEM-MIB') {
        // which it uses but does not import
        $contents = preg_replace('/\bInteger32, Unsigned32(?=\s+FROM SNMPv2-SMI)/', 'Integer32, Unsigned32, Counter64', $contents);
        $contents = preg_replace('/\bsysDescr,\s*sysUpTime,\s*ifDescr\s+FROM RFC1213-MIB\b/', 'sysDescr, sysUpTime FROM SNMPv2-MIB ifDescr FROM IF-MIB', $contents);
    }
    if (str_starts_with($mib, 'huawei/')) {
        $contents = huawei($contents);
    }
    file_put_contents(__DIR__ . '/.mibs/' . basename($mib), $contents);
    echo "$mib\n";
}

/**
 * Their notifications and groups, which we do not generate, need many more large MIBs
 */
function huawei(string $contents): string
{
    // comments, but not what looks like one in a description
    $contents = preg_replace_callback('/"[^"]*"|--[^\n]*/', fn (array $m) => $m[0][0] === '"' ? $m[0] : '', $contents);
    $contents = preg_replace(
        '/^[ \t]*[a-z][\w-]*\s+(?:NOTIFICATION-TYPE|NOTIFICATION-GROUP|OBJECT-GROUP|MODULE-COMPLIANCE)\b(?:(?!::=).)*?::=\s*\{[^}]*\}/ms',
        '',
        $contents,
    );
    $contents = preg_replace_callback('/\bIMPORTS\b.*?;/s', fn (array $m) => preg_replace(
        '/[\w-]+(?:\s*,\s*[\w-]+)*\s+FROM\s+(?:HUAWEI-(?!MIB\b)[\w-]+|NQA-MIB|MPLS-[\w-]+)/',
        '',
        $m[0],
    ), $contents, 1);
    // a type from one of those, and one name between this and HUAWEI-MIB
    $contents = preg_replace('/\bEnableValue\b/', 'INTEGER { enabled(1), disabled(2) }', $contents);
    $contents = preg_replace('/\{\s*hwL2Mgmt\s+\d+\s*\}/', "\$0\nhwL2Mgmt OBJECT IDENTIFIER ::= { hwDatacomm 42 }", $contents, 1);

    // some names are there twice
    $seen = [];

    return preg_replace_callback(
        '/^[ \t]*([a-zA-Z][\w-]*)\s+(?:OBJECT IDENTIFIER|OBJECT-IDENTITY)\b(?:(?!::=).)*?::=\s*\{[^}]*\}/ms',
        function (array $m) use (&$seen): string {
            $isRepeated = isset($seen[$m[1]]);
            $seen[$m[1]] = true;

            return $isRepeated ? '' : $m[0];
        },
        $contents,
    );
}
