<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp;

use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Snmp\Discovery\Discoverer;
use OpenSolutions\Parley\Snmp\Mib\Mibs;
use OpenSolutions\Parley\Snmp\Mib\SnmpFrameworkMib;
use OpenSolutions\Parley\Snmp\Security\Auth;
use OpenSolutions\Parley\Snmp\Security\Priv;
use OpenSolutions\Parley\Snmp\Transport\ExtSnmpTransport;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Snmp\Transport\Transport;

/**
 * A connection to a device
 *
 * Hosts can be a name, an IPv4 address or an IPv6 address. Timeouts are in seconds and are per attempt.
 */
final class Client
{
    public function __construct(public readonly Transport $transport)
    {
    }

    public static function v1(
        string $host,
        #[\SensitiveParameter] string $community,
        int $port = 161,
        float $timeout = 1.0,
        int $retries = 2,
    ): self {
        return new self(ExtSnmpTransport::v1($host, $community, $port, $timeout, $retries));
    }

    public static function v2c(
        string $host,
        #[\SensitiveParameter] string $community,
        int $port = 161,
        float $timeout = 1.0,
        int $retries = 2,
    ): self {
        return new self(ExtSnmpTransport::v2c($host, $community, $port, $timeout, $retries));
    }

    /**
     * The security level depends on what you provide: neither $auth nor $priv is noAuthNoPriv, just $auth is
     * authNoPriv and both is authPriv.
     *
     * NB: once a user has authenticated with a device, net-snmp remembers their credentials for the life of the PHP
     * process and ignores any others for that user and device. Restart long running processes after changing them.
     */
    public static function v3(
        string $host,
        string $user,
        ?Auth $auth = null,
        ?Priv $priv = null,
        int $port = 161,
        float $timeout = 1.0,
        int $retries = 2,
    ): self {
        return new self(ExtSnmpTransport::v3($host, $user, $auth, $priv, $port, $timeout, $retries));
    }

    /**
     * Use recorded output rather than a real device. See ReplayTransport for the format.
     */
    public static function replay(string $file): self
    {
        return new self(ReplayTransport::fromFile($file));
    }

    /**
     * The device, its interfaces, etc. as of now. Get it again for new values.
     */
    public function device(): Device
    {
        return new Device(new Discoverer($this));
    }

    /**
     * The device's SNMP agent
     */
    public function engine(): Engine
    {
        $mib = new SnmpFrameworkMib($this->fetch(SnmpFrameworkMib::OBJECTS));

        return new Engine($mib->snmpEngineID(), $mib->snmpEngineBoots(), $mib->snmpEngineTime(), $mib->snmpEngineMaxMessageSize());
    }

    /**
     * Changes the device. Either all of these are set or none are. For example:
     *
     *     $client->set([Snmpv2Mib::OBJECTS['sysContact'] . '.0' => 'noc@example.com']);
     *
     * @param array<string, int|string|Value> $values By OID, including the instance. At most 20. Integers and strings are INTEGER
     *                                                and OCTET STRING, and anything else has to be a Value.
     */
    public function set(array $values): void
    {
        $this->transport->set(array_map(fn (int|string|Value $value) => match (true) {
            is_int($value) => new Value(ValueType::Integer, $value),
            is_string($value) => new Value(ValueType::OctetString, $value),
            default => $value,
        }, $values));
    }

    /**
     * Everything in the MIBs that we have classes for, using the names from the MIBs
     */
    public function mibs(): Mibs
    {
        return new Mibs($this->transport);
    }

    /**
     * Request objects together rather than one by one
     *
     * @param array<string, string> $objects As in the OBJECTS constants of MIBs
     * @internal
     */
    public function fetch(array $objects): Transport
    {
        return new ReplayTransport($this->transport->get(array_map(fn (string $oid) => "$oid.0", array_values($objects))));
    }
}
