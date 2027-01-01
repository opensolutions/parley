<?php

declare(strict_types=1);

namespace Parley\Tools;

use Parley\Network\Neighbour;
use Parley\Snmp\Mib\AristaIfMib\AristaIfEntry;
use Parley\Snmp\Mib\AristaQueueMib\AristaEgressQueueEntry;
use Parley\Snmp\Mib\BridgeMib;
use Parley\Snmp\Mib\BridgeMib\Dot1dStpPortEntry;
use Parley\Snmp\Mib\BridgeMib\Dot1dTpFdbEntry;
use Parley\Snmp\Mib\CiscoCdpMib\CdpCacheEntry;
use Parley\Snmp\Mib\CiscoStpExtensionsMib\StpxSMSTInstanceEntry;
use Parley\Snmp\Mib\CiscoVtpMib\VlanTrunkPortEntry;
use Parley\Snmp\Mib\ExtremeFdbMib\ExtremeFdbMacExosFdbEntry;
use Parley\Snmp\Mib\ExtremePortMib\ExtremePortCongestionStatsEntry;
use Parley\Snmp\Mib\ExtremeSoftwareMonitorMib\ExtremeCpuMonitorSystemEntry;
use Parley\Snmp\Mib\ExtremeSoftwareMonitorMib\ExtremeMemoryMonitorSystemEntry;
use Parley\Snmp\Mib\ExtremeVlanMib\ExtremeVlanOpaqueEntry;
use Parley\Snmp\Mib\HuaweiEntityExtentMib\HwOpticalModuleInfoEntry;
use Parley\Snmp\Mib\HuaweiL2ifMib\HwL2IfHybridPortEntry;
use Parley\Snmp\Mib\HuaweiL2ifMib\HwL2IfTrunkPortEntry;
use Parley\Snmp\Mib\Ieee8023LagMib\Dot3adAggEntry;
use Parley\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortEntry;
use Parley\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortListEntry;
use Parley\Snmp\Mib\IfMib\IfEntry;
use Parley\Snmp\Mib\JuniperDomMib\JnxDomCurrentEntry;
use Parley\Snmp\Mib\JuniperDomMib\JnxDomCurrentLaneEntry;
use Parley\Snmp\Mib\JuniperCfgmgmtMib;
use Parley\Snmp\Mib\JuniperCosMib\JnxCosQstatEntry;
use Parley\Snmp\Mib\LldpMib\LldpRemEntry;
use Parley\Snmp\Mib\MauMib\IfMauAutoNegEntry;
use Parley\Snmp\Mib\MauMib\IfMauEntry;
use Parley\Snmp\Mib\MikrotikMib\MtxrNeighborTableEntry;
use Parley\Snmp\Mib\QBridgeMib\Dot1qVlanCurrentEntry;
use Parley\Snmp\Mib\QBridgeMib\Dot1qVlanStaticEntry;
use Parley\Snmp\Mib\SnmpFrameworkMib;
use Parley\Snmp\Mib\Snmpv2Mib;
use Parley\Snmp\Mib\TimetraLldpMib\TmnxLldpRemEntry;
use Parley\Snmp\Mib\TimetraServMib\TlsFdbInfoEntry;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;

/**
 * Removes anything identifiable from a recording of a device so that it can be used as a test.
 *
 * This only keeps what it knows to be safe: text and addresses which are not dealt with here are left out.
 */
final class Anonymiser
{
    /** What to record, and so all that is kept */
    public const array SUBTREES = [
        '1.3.6.1.2.1.1',            // system
        '1.3.6.1.2.1.2.2',          // interfaces
        '1.3.6.1.2.1.31.1.1',       // more on interfaces
        '1.3.6.1.2.1.31.1.2',       // interface stack
        '1.3.6.1.2.1.26',           // MAU-MIB
        '1.2.840.10006.300.43',     // IEEE8023-LAG-MIB
        '1.3.6.1.2.1.10.7.2',       // EtherLike-MIB: errors and duplex
        '1.3.6.1.2.1.10.7.11',      // EtherLike-MIB: the same errors in 64 bits
        '1.3.6.1.6.3.10.2.1',       // SNMP engine
        '1.3.6.1.4.1.30065.3.6.1.2.1.4', // ARISTA-QUEUE-MIB: sent and dropped
        '1.3.6.1.4.1.30065.3.6.1.2.1.5',
        '1.3.6.1.4.1.30065.3.6.1.2.1.6',
        '1.3.6.1.4.1.30065.3.6.1.2.1.7',
        '1.3.6.1.4.1.30065.3.9.1.1.1', // ARISTA-CONFIG-MAN-MIB: when it last changed
        '1.3.6.1.4.1.30065.3.9.1.1.2.1.2', // ARISTA-CONFIG-MAN-MIB: the time, source and destination of each change
        '1.3.6.1.4.1.30065.3.9.1.1.2.1.4',
        '1.3.6.1.4.1.30065.3.9.1.1.2.1.5',
        '1.3.6.1.4.1.30065.3.15.1', // ARISTA-IF-MIB
        '1.3.6.1.4.1.30065.3.22.1', // ARISTA-HARDWARE-UTILIZATION-MIB
        '1.3.6.1.4.1.9.9.43.1.1.1', // CISCO-CONFIG-MAN-MIB: when it last changed
        '1.3.6.1.4.1.9.9.43.1.1.2',
        '1.3.6.1.4.1.9.9.43.1.1.3',
        '1.3.6.1.4.1.9.9.548.1.3.1', // CISCO-ERR-DISABLE-MIB
        '1.3.6.1.4.1.2636.3.4.2',   // JUNIPER-ALARM-MIB
        self::JUNIPER_CLASSES,      // JUNIPER-COS-MIB: the names of queues
        '1.3.6.1.4.1.2636.3.15.4.1.7', // JUNIPER-COS-MIB: sent and dropped
        '1.3.6.1.4.1.2636.3.15.4.1.9',
        '1.3.6.1.4.1.2636.3.15.4.1.53',
        '1.3.6.1.4.1.2636.3.15.4.1.55',
        '1.3.6.1.4.1.2636.3.18.1.2', // JUNIPER-CFGMGMT-MIB: the last change
        '1.3.6.1.4.1.2636.3.18.1.4',
        '1.3.6.1.4.1.2636.3.18.1.5',
        '1.3.6.1.4.1.9.9.98.1.1.1', // CISCO-PAGP-MIB
        '1.3.6.1.4.1.1916.1.4.3',   // EXTREME-PORT-MIB's LAGs
        '1.3.6.1.4.1.1916.1.4.13.1', // EXTREME-PORT-MIB's transceivers
        '1.3.6.1.4.1.1916.1.4.14.1', // EXTREME-PORT-MIB's packets dropped due to congestion
        '1.3.6.1.2.1.4.24.3',       // IP-FORWARD-MIB: how many routes
        '1.3.6.1.2.1.4.24.6',
        '1.3.6.1.2.1.47.1.1.1',     // ENTITY-MIB: the hardware, which includes transceivers and their sensors
        '1.3.6.1.2.1.47.1.3.2',     // ENTITY-MIB: which hardware is which interface
        '1.3.6.1.2.1.99.1.1',       // ENTITY-SENSOR-MIB
        '1.3.6.1.4.1.30065.3.12',   // ARISTA-ENTITY-SENSOR-MIB
        '1.3.6.1.4.1.9.9.91.1',     // CISCO-ENTITY-SENSOR-MIB
        '1.3.6.1.4.1.2636.3.1',     // JUNIPER-MIB: the hardware
        '1.3.6.1.4.1.2636.3.60.1',  // JUNIPER-DOM-MIB
        '1.0.8802.1.1.2.1.3.7',     // LLDP-MIB: its own ports
        '1.0.8802.1.1.2.1.4.1',     // LLDP-MIB: neighbours, but not their addresses
        '1.3.6.1.4.1.9.9.23.1.2.1', // CISCO-CDP-MIB: neighbours
        '1.3.6.1.2.1.17.1',         // BRIDGE-MIB: ports
        '1.3.6.1.2.1.17.2',         // BRIDGE-MIB: spanning tree, and RSTP-MIB
        '1.3.6.1.2.1.17.4.3',       // BRIDGE-MIB: MAC addresses
        '1.3.6.1.2.1.17.7.1.2.2',   // Q-BRIDGE-MIB: MAC addresses
        '1.3.6.1.2.1.17.7.1.4',     // Q-BRIDGE-MIB: VLANs
        '1.3.6.1.4.1.9.9.46.1.3.1', // CISCO-VTP-MIB: VLANs
        '1.3.6.1.4.1.9.9.46.1.6.1', // CISCO-VTP-MIB: trunks
        '1.3.6.1.4.1.9.9.68.1.2.2', // CISCO-VLAN-MEMBERSHIP-MIB
        '1.3.6.1.4.1.9.9.82.1',     // CISCO-STP-EXTENSIONS-MIB
        '1.3.6.1.4.1.1916.1.16.4',  // EXTREME-FDB-MIB: MAC addresses
        '1.3.6.1.4.1.1916.1.2.1.2', // EXTREME-VLAN-MIB: VLANs
        '1.3.6.1.4.1.1916.1.2.6.1', // EXTREME-VLAN-MIB: their ports
        '1.3.6.1.4.1.2636.3.40.1.5.1', // JUNIPER-VLAN-MIB
        '1.3.6.1.4.1.14988.1.1.3', // MIKROTIK-MIB: health
        '1.3.6.1.4.1.14988.1.1.4.4', // MIKROTIK-MIB: the version of RouterOS
        '1.3.6.1.4.1.14988.1.1.7.3', // MIKROTIK-MIB: its serial number
        '1.3.6.1.4.1.14988.1.1.11.1', // MIKROTIK-MIB: neighbours
        '1.3.6.1.4.1.14988.1.1.14.1', // MIKROTIK-MIB: errors
        '1.3.6.1.4.1.14988.1.1.19.1', // MIKROTIK-MIB: transceivers
        '1.3.6.1.4.1.6527.3.1.2.1.1.1', // TIMETRA-SYSTEM-MIB: processor
        '1.3.6.1.4.1.6527.3.1.2.1.1.10', // TIMETRA-SYSTEM-MIB: memory
        '1.3.6.1.4.1.6527.3.1.2.1.1.11',
        '1.3.6.1.4.1.6527.3.1.2.2.1.8', // TIMETRA-CHASSIS-MIB: the hardware
        '1.3.6.1.4.1.6527.3.1.2.2.4.2', // TIMETRA-PORT-MIB: ports and their transceivers
        '1.3.6.1.4.1.6527.3.1.2.2.4.31', // TIMETRA-PORT-MIB: transceivers' readings
        '1.3.6.1.4.1.6527.3.1.2.2.4.66', // TIMETRA-PORT-MIB: the same, by lane
        '1.3.6.1.4.1.6527.3.1.2.4.2.2', // TIMETRA-SERV-MIB: services
        '1.3.6.1.4.1.6527.3.1.2.4.2.4', // TIMETRA-SERV-MIB: MAC addresses
        '1.3.6.1.4.1.6527.3.1.2.4.3.2', // TIMETRA-SAP-MIB: their ports
        '1.3.6.1.4.1.6527.3.1.2.59.4.1', // TIMETRA-LLDP-MIB: neighbours, but not their addresses
        '1.3.6.1.4.1.2011.5.25.31.1.1', // HUAWEI-ENTITY-EXTENT-MIB: the hardware and transceivers
        '1.3.6.1.4.1.2011.5.25.42.1.1', // HUAWEI-L2IF-MIB: the VLANs of ports
        '1.3.6.1.4.1.2011.5.25.42.2.1.3', // HUAWEI-L2MAM-MIB: MAC addresses
        '1.3.6.1.4.1.2011.5.25.42.3.1.1', // HUAWEI-L2VLAN-MIB
        '1.3.6.1.4.1.2636.3.48.1.3.1', // JUNIPER-L2ALD-MIB
        '1.3.6.1.2.1.131.1.1',      // ENTITY-STATE-MIB
        '1.3.6.1.2.1.25.2.3',       // HOST-RESOURCES-MIB: memory and disks
        '1.3.6.1.2.1.25.3.3',       // HOST-RESOURCES-MIB: processors
        '1.3.6.1.4.1.9.9.13.1',     // CISCO-ENVMON-MIB
        '1.3.6.1.4.1.9.9.48.1.1',   // CISCO-MEMORY-POOL-MIB
        '1.3.6.1.4.1.9.9.109.1.1.1', // CISCO-PROCESS-MIB
        '1.3.6.1.4.1.9.9.117.1.1.2', // CISCO-ENTITY-FRU-CONTROL-MIB: power supplies
        '1.3.6.1.4.1.9.9.117.1.4.1', // CISCO-ENTITY-FRU-CONTROL-MIB: fans
        '1.3.6.1.4.1.9.9.221.1.1',  // CISCO-ENHANCED-MEMPOOL-MIB
        '1.3.6.1.4.1.1916.1.1.1.7', // EXTREME-SYSTEM-MIB: whether it is too hot
        '1.3.6.1.4.1.1916.1.1.1.8', // EXTREME-SYSTEM-MIB: temperature
        '1.3.6.1.4.1.1916.1.1.1.9', // EXTREME-SYSTEM-MIB: fans
        '1.3.6.1.4.1.1916.1.1.1.27', // EXTREME-SYSTEM-MIB: power supplies
        '1.3.6.1.4.1.1916.1.32.1.2', // EXTREME-SOFTWARE-MONITOR-MIB: processors
        '1.3.6.1.4.1.1916.1.32.1.4',
        '1.3.6.1.4.1.1916.1.32.2.2', // EXTREME-SOFTWARE-MONITOR-MIB: memory
    ];

    /** What to record for each VLAN with Cisco, as there is a copy of BRIDGE-MIB for each */
    public const array VLAN_SUBTREES = [
        '1.3.6.1.2.1.17.1.4',       // ports
        '1.3.6.1.2.1.17.2',         // spanning tree
        '1.3.6.1.2.1.17.4.3',       // MAC addresses
    ];

    /** Text about the hardware, which is the vendor's. Serial numbers, asset tags, etc. are in other columns. */
    private const array HARDWARE_TEXT = [
        '1.3.6.1.2.1.47.1.1.1.1.2',      // entPhysicalDescr
        '1.3.6.1.2.1.47.1.1.1.1.7',      // entPhysicalName
        '1.3.6.1.2.1.47.1.1.1.1.8',      // entPhysicalHardwareRev
        '1.3.6.1.2.1.47.1.1.1.1.10',     // entPhysicalSoftwareRev
        '1.3.6.1.2.1.47.1.1.1.1.12',     // entPhysicalMfgName
        '1.3.6.1.2.1.47.1.1.1.1.13',     // entPhysicalModelName
        '1.3.6.1.2.1.99.1.1.1.6',        // entPhySensorUnitsDisplay
        '1.3.6.1.4.1.2636.3.1.2',        // jnxBoxDescr
        '1.3.6.1.4.1.2636.3.1.8.1.6',    // jnxContentsDescr
        '1.3.6.1.4.1.2636.3.1.13.1.5',   // jnxOperatingDescr
        '1.3.6.1.4.1.9.9.13.1.3.1.2',    // ciscoEnvMonTemperatureStatusDescr
        '1.3.6.1.4.1.9.9.13.1.4.1.2',    // ciscoEnvMonFanStatusDescr
        '1.3.6.1.4.1.9.9.13.1.5.1.2',    // ciscoEnvMonSupplyStatusDescr
        '1.3.6.1.4.1.9.9.48.1.1.1.2',    // ciscoMemoryPoolName
        '1.3.6.1.4.1.9.9.221.1.1.1.1.3', // cempMemPoolName
        '1.3.6.1.4.1.9.9.23.1.2.1.1.5',  // cdpCacheVersion
        '1.3.6.1.4.1.9.9.23.1.2.1.1.8',  // cdpCachePlatform
        '1.3.6.1.4.1.6527.3.1.2.2.1.8.1.8',  // tmnxHwName
        '1.3.6.1.4.1.6527.3.1.2.2.4.2.1.29', // tmnxPortTransceiverModelNumber
        '1.3.6.1.4.1.2011.5.25.31.1.1.3.1.24', // hwEntityOpticalVenderName
        '1.3.6.1.4.1.2011.5.25.31.1.1.3.1.25', // hwEntityOpticalVenderPn
        '1.3.6.1.4.1.1916.1.4.13.1.1.1', // extremePortMauType
        '1.3.6.1.4.1.1916.1.4.13.1.1.2', // extremePortMauVendorName
        '1.3.6.1.4.1.30065.3.15.1.1.1.10', // aristaIfErrDisabledReason
        '1.3.6.1.4.1.14988.1.1.3.100.1.2', // mtxrGaugeName
        '1.3.6.1.4.1.14988.1.1.4.4', // mtxrLicVersion
        '1.3.6.1.4.1.14988.1.1.11.1.1.4', // mtxrNeighborVersion
        '1.3.6.1.4.1.14988.1.1.11.1.1.5', // mtxrNeighborPlatform
        '1.3.6.1.4.1.14988.1.1.19.1.1.11', // mtxrOpticalVendorName
        '1.3.6.1.4.1.14988.1.1.19.1.1.14', // mtxrOpticalVendorPartNumber
        '1.3.6.1.4.1.14988.1.1.19.1.1.18', // mtxrOpticalSupportedRates
    ];

    /** The names of VLANs, and of neighbours' interfaces. Any words which are not usual in the name of an interface are replaced. */
    private const array NAMES = [
        '1.0.8802.1.1.2.1.3.7.1.4',         // lldpLocPortDesc
        '1.0.8802.1.1.2.1.4.1.1.8',         // lldpRemPortDesc
        '1.3.6.1.4.1.6527.3.1.2.59.4.1.1.8', // tmnxLldpRemPortDesc
        '1.3.6.1.4.1.6527.3.1.2.4.2.2.1.29', // svcName
        '1.3.6.1.4.1.2011.5.25.42.3.1.1.1.1.2', // hwL2VlanDescr
        '1.3.6.1.4.1.2011.5.25.42.3.1.1.1.1.17', // hwL2VlanName
        '1.3.6.1.4.1.9.9.23.1.2.1.1.7',     // cdpCacheDevicePort
        '1.3.6.1.4.1.9.9.46.1.3.1.1.4',     // vtpVlanName
        '1.3.6.1.2.1.17.7.1.4.3.1.1',       // dot1qVlanStaticName
        '1.3.6.1.4.1.1916.1.2.1.2.1.2',     // extremeVlanIfDescr
        '1.3.6.1.4.1.2636.3.40.1.5.1.5.1.2', // jnxExVlanName
        '1.3.6.1.4.1.2636.3.48.1.3.1.1.2',  // jnxL2aldVlanName
    ];

    /** These can be a MAC address, a name, etc. */
    private const array IDS = [
        '1.0.8802.1.1.2.1.3.7.1.3',         // lldpLocPortId
        '1.0.8802.1.1.2.1.4.1.1.5',         // lldpRemChassisId
        '1.0.8802.1.1.2.1.4.1.1.7',         // lldpRemPortId
        '1.3.6.1.4.1.6527.3.1.2.59.4.1.1.5', // tmnxLldpRemChassisId
        '1.3.6.1.4.1.6527.3.1.2.59.4.1.1.7', // tmnxLldpRemPortId
    ];

    /** The names of neighbours */
    private const array DEVICES = [
        '1.0.8802.1.1.2.1.4.1.1.9',         // lldpRemSysName
        '1.3.6.1.4.1.6527.3.1.2.59.4.1.1.9', // tmnxLldpRemSysName
        '1.3.6.1.4.1.9.9.23.1.2.1.1.6',     // cdpCacheDeviceId
        '1.3.6.1.4.1.9.9.23.1.2.1.1.17',    // cdpCacheSysName
        '1.3.6.1.4.1.14988.1.1.11.1.1.6',   // mtxrNeighborIdentity
    ];

    /** Two bytes of priority followed by a MAC address */
    private const array BRIDGE_IDS = [
        '1.3.6.1.2.1.17.2.5',               // dot1dStpDesignatedRoot
        '1.3.6.1.2.1.17.2.15.1.6',          // dot1dStpPortDesignatedRoot
        '1.3.6.1.2.1.17.2.15.1.8',          // dot1dStpPortDesignatedBridge
        '1.3.6.1.4.1.9.9.82.1.14.5.1.5',    // stpxSMSTInstanceCISTRegionalRoot
    ];

    /** Tables with a MAC address in their index, and how many numbers are after it */
    private const array MAC_INDEXES = ['1.3.6.1.2.1.17.4.3.1' => 0, '1.3.6.1.2.1.17.7.1.2.2.1' => 0, '1.3.6.1.4.1.1916.1.16.4.1' => 1, '1.3.6.1.4.1.6527.3.1.2.4.2.4.1' => 0, self::HUAWEI_MACS => 3];

    /** After the address in the index are the VLAN and the name of any virtual switch, which is usually 0 */
    private const string HUAWEI_MACS = '1.3.6.1.4.1.2011.5.25.42.2.1.3.1';

    /** jnxCosFcQueueNr, which has the name of a forwarding class in its index */
    private const string JUNIPER_CLASSES = '1.3.6.1.4.1.2636.3.15.2.1.2';

    /** Those which are there by default. Any others are from the device's config. */
    private const array DEFAULT_CLASSES = ['best-effort', 'expedited-forwarding', 'assured-forwarding', 'network-control', 'fcoe', 'no-loss', 'mcast'];

    /** hrStorageDescr, which also has the names of file systems */
    private const string STORAGE = '1.3.6.1.2.1.25.2.3.1.3';

    /** As MikroTik has them. For example: 00:1B:2C:3D:4E:5F */
    private const string MAC_TEXT = '/^([0-9a-f]{2}[:-]){5}[0-9a-f]{2}$|^([0-9a-f]{4}\.){2}[0-9a-f]{4}$/i';

    /** Memory, and the file systems that EOS, Junos and RouterOS have */
    private const string STORAGE_NAMES = '~^((ram|main memory|system disk|(physical|virtual|cached|shared|available|swap) (memory|space)|memory buffers)\b|(flash|tmp|root|log|core)$|[\w/.:, -]+, mounted on: /[\w/.-]*$)~i';

    private const array SERIAL_NUMBERS = [
        '1.3.6.1.2.1.47.1.1.1.1.11',        // entPhysicalSerialNum
        '1.3.6.1.4.1.14988.1.1.7.3',        // mtxrSerialNumber
        '1.3.6.1.4.1.14988.1.1.19.1.1.12',  // mtxrOpticalVendorSerial
    ];

    /** Each of these has the names of interfaces */
    private const array INTERFACE_NAMES = [
        '1.3.6.1.2.1.2.2.1.2',              // ifDescr
        '1.3.6.1.2.1.31.1.1.1.1',           // ifName
        '1.3.6.1.4.1.14988.1.1.14.1.1.2',   // mtxrInterfaceStatsName
        '1.3.6.1.4.1.14988.1.1.19.1.1.2',   // mtxrOpticalName
    ];

    private const string NAME = 'device01';

    /** Something with at least one letter. For example: Port-Channel1, X670G2-48x-4q */
    private const string WORD = '/[\w\x80-\xFF-]*[a-z\x80-\xFF][\w\x80-\xFF-]*/i';

    /**
     * What interfaces are called when it is the vendor, rather than a person, who names them. In lower case, and without
     * numbers or punctuation. Any other word in the name of an interface could be that of a VLAN, a customer, etc.
     */
    private const array INTERFACE_WORDS = [
        'ae', 'aggregate', 'aux', 'bme', 'bond', 'br', 'bridge', 'bundle', 'bundleether', 'bvi', 'cbp', 'channel', 'console',
        'cpu', 'default', 'demux', 'docker', 'dsc', 'dummy', 'em', 'esi', 'et', 'eth', 'ether', 'ethernet', 'fa', 'fastethernet', 'fibre',
        'fortygige', 'fortygigabitethernet', 'fti', 'fourhundredgige', 'fxp', 'ge', 'gi', 'gige', 'gigabit', 'gigabitethernet', 'gr',
        'gre', 'hu', 'hundredgige', 'hundredgigabitethernet', 'in', 'inband', 'inloopback', 'interface', 'internal', 'ip',
        'ipip', 'irb', 'jsrv', 'lag', 'lc', 'level', 'lo', 'loopback', 'lsi', 'lt', 'management', 'me', 'meth', 'mgmt',
        'mgmteth', 'mif', 'mt', 'mtun', 'null', 'nu', 'nve', 'oob', 'out', 'pd', 'pe', 'peer', 'pfe', 'pfh', 'pimd', 'pime', 'pip', 'po',
        'port', 'portchannel', 'pp', 'ppp', 'rbeb', 'reth', 'rp', 'rsp', 'rtif', 'sit', 'slot', 'st', 'stack', 'stackport',
        'stacksubport', 'svi', 'swp', 'system', 'tap', 'te', 'tengige', 'tengigabitethernet', 'tengigabitethernetxge',
        'trk', 'trunk', 'tu', 'tun', 'tunnel', 'tunl', 'twe', 'twentyfivegige', 'twentyfivegigabitethernet',
        'twohundredgige', 'ud', 'unit', 'unrouted', 'ut', 'veth', 'virtual', 'virtualrouter', 'vl', 'vlan', 'vlanif', 'vme', 'vt', 'vtep',
        'vxlan', 'xe', 'xge', 'xgigabitethernet',
    ];

    /** @var array<string, string> Fake MAC addresses by real one, so that those which were the same still are */
    private array $macs = [];

    /** @var array<string, string> Fake serial numbers by real one */
    private array $serialNumbers = [];

    /** @var array<string, string> Fake words by real one */
    private array $words = [];

    /** @var array<string, string> Fake names of neighbours by real one */
    private array $neighbours = [];

    /** @var array<string, true> Text for a person to check */
    public private(set) array $text = [];

    /** @var list<string> The words in the names of interfaces which were replaced */
    public array $replaced {
        get => array_map(strval(...), array_keys($this->words));
    }

    /**
     * @param array<string, Value> $values
     * @return array<string, Value>
     */
    public function anonymise(array $values): array
    {
        $names = $this->names($values);
        $description = self::instance(Snmpv2Mib::OBJECTS['sysDescr']);
        // the names of interfaces can include the model
        $known = self::words((string) ($values[$description]->raw ?? ''));
        $replace = [
            self::instance(Snmpv2Mib::OBJECTS['sysName']) => self::NAME,
            self::instance(Snmpv2Mib::OBJECTS['sysContact']) => 'noc@example.com',
            self::instance(Snmpv2Mib::OBJECTS['sysLocation']) => 'Location',
            self::instance(JuniperCfgmgmtMib::OBJECTS['jnxCmCfgChgLatestUser']) => 'user1',
            self::instance(SnmpFrameworkMib::OBJECTS['snmpEngineID']) => "\x80\x00\x00\x00\x04" . self::NAME,
        ];

        $safe = [];
        foreach ($values as $oid => $value) {
            if (!self::isIn($oid, self::SUBTREES)) {
                continue;
            }
            // those of a virtual switch have its name in the OID
            if (self::isIn($oid, [self::HUAWEI_MACS]) && !str_ends_with($oid, '.1.48')) {
                continue;
            }

            if (self::isIn($oid, [self::JUNIPER_CLASSES])) {
                $name = implode('', array_map(fn (string $id) => chr((int) $id), array_slice(explode('.', $oid), substr_count(self::JUNIPER_CLASSES, '.') + 2)));
                if (!in_array($name, self::DEFAULT_CLASSES, true)) {
                    continue;
                }
            }

            $text = $value->type === ValueType::OctetString ? (string) $value->raw : null;

            $new = match (true) {
                $value->type === ValueType::IpAddress => null,
                self::isIn($oid, self::trafficColumns()) => 0,
                $text === null, $text === '' => $value->raw,
                isset($replace[$oid]) => $replace[$oid],
                self::isIn($oid, [IfEntry::COLUMNS['alias']]) => 'Description of ' . substr($oid, strlen(IfEntry::COLUMNS['alias']) + 1),
                self::isIn($oid, self::macColumns()) => $this->mac($text),
                self::isIn($oid, self::binaryColumns()) => $text,
                self::isIn($oid, self::BRIDGE_IDS) => strlen($text) === 8 ? substr($text, 0, 2) . $this->mac(substr($text, 2)) : null,
                self::isIn($oid, self::DEVICES) => $this->neighbour($text),
                self::isIn($oid, self::NAMES) => $this->text($this->interfaceName($text, $known), $names),
                self::isIn($oid, self::IDS) => match (true) {
                    preg_match(self::MAC_TEXT, $text) === 1 => strtoupper(implode(':', str_split(bin2hex((string) $this->mac(pack('H*', preg_replace('/[:.-]/', '', $text)))), 2))),
                    preg_match('/^[\x20-\x7E]+$/', $text) === 1 => $this->text($this->interfaceName($text, $known), $names),
                    default => $this->mac($text),
                },
                self::isIn($oid, self::SERIAL_NUMBERS) => $this->serialNumber($text),
                self::isIn($oid, [self::STORAGE]) => preg_match(self::STORAGE_NAMES, $text) === 1 ? $this->text($text, $names) : null,
                self::isIn($oid, self::numberColumns()) => preg_match('/^[-+\d., ]+$/', $text) === 1 ? $text : null,
                $oid === $description, self::isIn($oid, self::HARDWARE_TEXT) => $this->text($text, $names),
                self::isIn($oid, self::INTERFACE_NAMES) => $this->text(
                    $this->interfaceName($text, $known),
                    $names,
                ),
                default => null,
            };

            if ($new !== null) {
                $safe[$this->index($oid)] = new Value($value->type, $new);
            }
        }

        return $safe;
    }

    /**
     * In the format which ReplayTransport reads
     *
     * @param array<string, Value> $values
     */
    public static function format(array $values): string
    {
        $lines = '';
        foreach ($values as $oid => $value) {
            $lines .= ".$oid = " . match ($value->type) {
                ValueType::Integer => "INTEGER: $value->raw",
                ValueType::Unsigned => "Gauge32: $value->raw",
                ValueType::Counter64 => "Counter64: $value->raw",
                ValueType::TimeTicks => "Timeticks: ($value->raw)",
                ValueType::ObjectIdentifier => "OID: .$value->raw",
                ValueType::IpAddress => "IpAddress: $value->raw",
                ValueType::Float => "Opaque: Float: $value->raw",
                ValueType::OctetString => self::formatString((string) $value->raw),
            } . "\n";
        }

        return $lines;
    }

    private static function formatString(string $value): string
    {
        return match (true) {
            $value === '' => '""',
            preg_match('/^[\x20-\x7E]+$/', $value) === 1 => 'STRING: "' . addcslashes($value, '"\\') . '"',
            default => 'Hex-STRING: ' . strtoupper(implode(' ', str_split(bin2hex($value), 2))),
        };
    }

    /** Junos has BUILTIN for what has none, and others N/A */
    private function serialNumber(string $serialNumber): string
    {
        $real = trim($serialNumber, " \0");

        return in_array($real, ['', 'BUILTIN', 'N/A'], true) ? $real : $this->serialNumbers[$real] ??= 'SERIAL' . count($this->serialNumbers) + 1;
    }

    /**
     * What the device calls itself, with and without its domain, as this can be in other text
     *
     * @param array<string, Value> $values
     * @return list<string>
     */
    private function names(array $values): array
    {
        $name = (string) ($values[self::instance(Snmpv2Mib::OBJECTS['sysName'])]->raw ?? '');

        return array_values(array_filter([$name, explode('.', $name)[0]], fn (string $n) => $n !== ''));
    }

    private function text(string $text, array $names): string
    {
        $text = str_ireplace($names, self::NAME, $text);
        // things which can be in sysDescr
        preg_match_all('/\bversion:? v?(\d+(?:\.\d+){3})\b/i', $text, $versions); // which can look like an IP address
        $text = preg_replace_callback(
            '/\b\d{1,3}(\.\d{1,3}){3}\b(?!\.)/',
            fn (array $m) => in_array($m[0], $versions[1], true) ? $m[0] : '192.0.2.1',
            $text,
        );
        $text = preg_replace('/\b([0-9a-f]{2}[:-]){5}[0-9a-f]{2}\b/i', '02:00:00:00:00:00', $text);
        $text = preg_replace('/\b(s\/?n|serial( (number|no\.?))?)[ :#=]+\S+/i', '$1 X', $text);
        $this->text[$text] = true;

        return $text;
    }

    /**
     * @param list<string> $known Words which are safe
     */
    private function interfaceName(string $name, array $known): string
    {
        return preg_replace_callback(self::WORD, function (array $m) use ($known): string {
            $word = strtolower(preg_replace('/[\d_-]/', '', $m[0]));

            return in_array($word, self::INTERFACE_WORDS, true) || in_array($m[0], $known, true)
                ? $m[0]
                : $this->words[$m[0]] ??= 'name' . count($this->words) + 1;
        }, $name);
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        preg_match_all(self::WORD, $text, $matches);

        return $matches[0];
    }

    private function mac(string $mac): ?string
    {
        if (strlen($mac) !== 6) {
            return null;
        }

        // all zeros is no address rather than an address
        return trim($mac, "\0") === '' ? $mac : $this->macs[$mac] ??= "\x02\x00\x00" . substr(pack('N', count($this->macs) + 1), 1);
    }

    /** An OID, with any MAC address in it replaced */
    private function index(string $oid): string
    {
        $after = array_find(self::MAC_INDEXES, fn (int $_, string $table) => self::isIn($oid, [$table]));
        if ($after === null) {
            return $oid;
        }

        $ids = explode('.', $oid);
        $mac = (string) $this->mac(implode('', array_map(fn (string $id) => chr((int) $id), array_slice($ids, -6 - $after, 6))));
        array_splice($ids, -6 - $after, 6, array_map(ord(...), str_split($mac)));

        return implode('.', $ids);
    }

    /** The same neighbour still has the same name, with or without its domain */
    private function neighbour(string $name): string
    {
        return $this->neighbours[Neighbour::key($name)] ??= 'neighbour' . count($this->neighbours) + 1;
    }

    private static function instance(string $oid): string
    {
        return "$oid.0";
    }

    /**
     * @param list<string> $subtrees
     */
    private static function isIn(string $oid, array $subtrees): bool
    {
        return array_any($subtrees, fn (string $subtree) => str_starts_with($oid, "$subtree."));
    }

    /** @return list<string> */
    private static function trafficColumns(): array
    {
        $columns = array_filter(
            IfEntry::COLUMNS,
            fn (string $name) => preg_match('/^(in|out|hcIn|hcOut)[A-Z]/', $name) === 1,
            ARRAY_FILTER_USE_KEY,
        );

        return [
            ...array_values($columns),
            ExtremePortCongestionStatsEntry::COLUMNS['pkts'],
            AristaEgressQueueEntry::COLUMNS['queuePkts'],
            AristaEgressQueueEntry::COLUMNS['queueBytes'],
            JnxCosQstatEntry::COLUMNS['txedPkts'],
            JnxCosQstatEntry::COLUMNS['txedBytes'],
            AristaIfEntry::COLUMNS['inPktRate'],
            AristaIfEntry::COLUMNS['outPktRate'],
            AristaIfEntry::COLUMNS['inOctetRate'],
            AristaIfEntry::COLUMNS['outOctetRate'],
        ];
    }

    /** @return list<string> */
    private static function macColumns(): array
    {
        return [
            IfEntry::COLUMNS['physAddress'],
            Dot3adAggEntry::COLUMNS['macAddress'],
            Dot3adAggEntry::COLUMNS['actorSystemID'],
            Dot3adAggEntry::COLUMNS['partnerSystemID'],
            Dot3adAggPortEntry::COLUMNS['actorSystemID'],
            Dot3adAggPortEntry::COLUMNS['partnerAdminSystemID'],
            Dot3adAggPortEntry::COLUMNS['partnerOperSystemID'],
            BridgeMib::OBJECTS['dot1dBaseBridgeAddress'],
            Dot1dTpFdbEntry::COLUMNS['address'],
            ExtremeFdbMacExosFdbEntry::COLUMNS['macAddress'],
            TlsFdbInfoEntry::COLUMNS['macAddr'],
            MtxrNeighborTableEntry::COLUMNS['macAddress'],
        ];
    }

    /** @return list<string> Those which are numbers as text, or lists of them */
    private static function numberColumns(): array
    {
        return array_values([
            ...ExtremeCpuMonitorSystemEntry::COLUMNS,
            ...ExtremeMemoryMonitorSystemEntry::COLUMNS,
            HwOpticalModuleInfoEntry::COLUMNS['opticalLaneBiasCurrent'],
            HwOpticalModuleInfoEntry::COLUMNS['opticalLaneRxPower'],
            HwOpticalModuleInfoEntry::COLUMNS['opticalLaneTxPower'],
        ]);
    }

    /** @return list<string> */
    private static function binaryColumns(): array
    {
        return [
            Dot3adAggPortListEntry::COLUMNS['ports'],
            Dot3adAggPortEntry::COLUMNS['actorAdminState'],
            Dot3adAggPortEntry::COLUMNS['actorOperState'],
            Dot3adAggPortEntry::COLUMNS['partnerAdminState'],
            Dot3adAggPortEntry::COLUMNS['partnerOperState'],
            IfMauEntry::COLUMNS['typeListBits'],
            IfMauAutoNegEntry::COLUMNS['capabilityBits'],
            IfMauAutoNegEntry::COLUMNS['capAdvertisedBits'],
            IfMauAutoNegEntry::COLUMNS['capReceivedBits'],
            JnxDomCurrentEntry::COLUMNS['currentAlarms'],
            JnxDomCurrentEntry::COLUMNS['lastAlarms'],
            JnxDomCurrentEntry::COLUMNS['currentWarnings'],
            JnxDomCurrentLaneEntry::COLUMNS['currentLaneAlarms'],
            JnxDomCurrentLaneEntry::COLUMNS['laneLastAlarms'],
            JnxDomCurrentLaneEntry::COLUMNS['currentLaneWarnings'],
            TmnxLldpRemEntry::COLUMNS['sysCapSupported'],
            TmnxLldpRemEntry::COLUMNS['sysCapEnabled'],
            HwL2IfTrunkPortEntry::COLUMNS['allowPassVlanListLow'],
            HwL2IfTrunkPortEntry::COLUMNS['allowPassVlanListHigh'],
            HwL2IfHybridPortEntry::COLUMNS['taggedVlanListLow'],
            HwL2IfHybridPortEntry::COLUMNS['taggedVlanListHigh'],
            HwL2IfHybridPortEntry::COLUMNS['unTaggedVlanListLow'],
            HwL2IfHybridPortEntry::COLUMNS['unTaggedVlanListHigh'],
            LldpRemEntry::COLUMNS['sysCapSupported'],
            LldpRemEntry::COLUMNS['sysCapEnabled'],
            CdpCacheEntry::COLUMNS['capabilities'],
            Dot1dStpPortEntry::COLUMNS['portDesignatedPort'],
            Dot1qVlanCurrentEntry::COLUMNS['currentEgressPorts'],
            Dot1qVlanCurrentEntry::COLUMNS['currentUntaggedPorts'],
            Dot1qVlanStaticEntry::COLUMNS['staticEgressPorts'],
            Dot1qVlanStaticEntry::COLUMNS['staticUntaggedPorts'],
            ExtremeVlanOpaqueEntry::COLUMNS['taggedPorts'],
            ExtremeVlanOpaqueEntry::COLUMNS['untaggedPorts'],
            StpxSMSTInstanceEntry::COLUMNS['vlansMapped1k2k'],
            StpxSMSTInstanceEntry::COLUMNS['vlansMapped3k4k'],
            VlanTrunkPortEntry::COLUMNS['vlanTrunkPortVlansEnabled'],
            VlanTrunkPortEntry::COLUMNS['vlanTrunkPortVlansEnabled2k'],
            VlanTrunkPortEntry::COLUMNS['vlanTrunkPortVlansEnabled3k'],
            VlanTrunkPortEntry::COLUMNS['vlanTrunkPortVlansEnabled4k'],
        ];
    }
}
