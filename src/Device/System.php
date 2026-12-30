<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Device;

use OpenSolutions\Snmp\Mib\Snmpv2Mib;
use OpenSolutions\Snmp\Type\TimeTicks;

/**
 * What a device says about itself. From SNMPv2-MIB.
 */
final class System extends ObjectGroup
{
    protected const array OBJECTS = [
        Snmpv2Mib::OBJECTS['sysDescr'],
        Snmpv2Mib::OBJECTS['sysObjectID'],
        Snmpv2Mib::OBJECTS['sysUpTime'],
        Snmpv2Mib::OBJECTS['sysContact'],
        Snmpv2Mib::OBJECTS['sysName'],
        Snmpv2Mib::OBJECTS['sysLocation'],
        Snmpv2Mib::OBJECTS['sysServices'],
    ];

    /** Usually includes the model and software version */
    public ?string $description {
        get => $this->string(Snmpv2Mib::OBJECTS['sysDescr']);
    }

    /** The vendor's OID for this type of device */
    public ?string $objectId {
        get => $this->string(Snmpv2Mib::OBJECTS['sysObjectID']);
    }

    /** Since the SNMP agent, rather than necessarily the device, started. Wraps after about 497 days. */
    public ?TimeTicks $uptime {
        get => $this->timeTicks(Snmpv2Mib::OBJECTS['sysUpTime']);
    }

    /** Who is responsible for the device */
    public ?string $contact {
        get => $this->string(Snmpv2Mib::OBJECTS['sysContact']);
    }

    /** Usually the host name */
    public ?string $name {
        get => $this->string(Snmpv2Mib::OBJECTS['sysName']);
    }

    /** Where the device is */
    public ?string $location {
        get => $this->string(Snmpv2Mib::OBJECTS['sysLocation']);
    }

    /** A sum of 2^(L-1) for each layer L that the device works at. For example, 6 is layers 2 and 3. */
    public ?int $services {
        get => $this->int(Snmpv2Mib::OBJECTS['sysServices']);
    }
}
