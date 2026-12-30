<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Device;

use OpenSolutions\Snmp\Mib\SnmpFrameworkMib;
use OpenSolutions\Snmp\Type\EngineId;

/**
 * A device's SNMP agent. From SNMP-FRAMEWORK-MIB.
 */
final class Engine extends ObjectGroup
{
    protected const array OBJECTS = [
        SnmpFrameworkMib::OBJECTS['snmpEngineID'],
        SnmpFrameworkMib::OBJECTS['snmpEngineBoots'],
        SnmpFrameworkMib::OBJECTS['snmpEngineTime'],
        SnmpFrameworkMib::OBJECTS['snmpEngineMaxMessageSize'],
    ];

    /** Unique to this agent */
    public ?EngineId $id {
        get => $this->engineId(SnmpFrameworkMib::OBJECTS['snmpEngineID']);
    }

    /** How many times the agent has started */
    public ?int $boots {
        get => $this->int(SnmpFrameworkMib::OBJECTS['snmpEngineBoots']);
    }

    /** Seconds since the agent last started. Unlike the system uptime, this lasts 68 years. */
    public ?int $time {
        get => $this->int(SnmpFrameworkMib::OBJECTS['snmpEngineTime']);
    }

    /** The largest message, in bytes, that the agent can send or receive */
    public ?int $maxMessageSize {
        get => $this->int(SnmpFrameworkMib::OBJECTS['snmpEngineMaxMessageSize']);
    }
}
