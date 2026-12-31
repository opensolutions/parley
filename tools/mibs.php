<?php

/**
 * The MIBs to generate classes for: everything in them, or MIB => [just these tables]
 */
return [
    'IF-MIB',
    'SNMPv2-MIB',
    'SNMP-FRAMEWORK-MIB',
    'IEEE8023-LAG-MIB',
    'MAU-MIB',
    'IANA-MAU-MIB',
    'EXTREME-PORT-MIB' => ['extremePortLoadshare2Table'],
    'ENTITY-MIB' => ['entPhysicalTable', 'entAliasMappingTable'],
    'ENTITY-SENSOR-MIB',
    'ARISTA-ENTITY-SENSOR-MIB' => ['aristaEntSensorThresholdTable'],
    'CISCO-ENTITY-SENSOR-MIB' => ['entSensorValueTable', 'entSensorThresholdTable'],
    'JUNIPER-DOM-MIB' => ['jnxDomCurrentTable', 'jnxDomModuleLaneTable'],
];
