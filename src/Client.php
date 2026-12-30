<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp;

use OpenSolutions\Snmp\Device\Engine;
use OpenSolutions\Snmp\Device\Lag;
use OpenSolutions\Snmp\Device\Media;
use OpenSolutions\Snmp\Device\System;
use OpenSolutions\Snmp\Exception\NoSuchRowException;
use OpenSolutions\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Snmp\Mib\Mibs;
use OpenSolutions\Snmp\Mib\Table;
use OpenSolutions\Snmp\Security\Auth;
use OpenSolutions\Snmp\Security\Priv;
use OpenSolutions\Snmp\Transport\ExtSnmpTransport;
use OpenSolutions\Snmp\Transport\ReplayTransport;
use OpenSolutions\Snmp\Transport\Transport;

/**
 * An SNMP device.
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
     * The device's name, description, uptime, etc. as of now
     */
    public function system(): System
    {
        return new System($this->transport);
    }

    /**
     * The device's SNMP agent as of now
     */
    public function engine(): Engine
    {
        return new Engine($this->transport);
    }

    /**
     * All interfaces by ifIndex. Only the columns that you use are requested from the device.
     *
     * @return Table<IfEntry>
     */
    public function interfaces(): Table
    {
        return $this->mibs()->ifMib()->ifTable();
    }

    /**
     * @throws NoSuchRowException
     */
    public function interface(int $ifIndex): IfEntry
    {
        return $this->mibs()->ifMib()->ifEntry($ifIndex);
    }

    /**
     * Link aggregation groups. Also known as port channels, bundles, trunks, aggregated Ethernet...
     *
     * @return array<int, Lag> By the ifIndex of the LAG
     */
    public function lags(): array
    {
        return Lag::all($this);
    }

    /**
     * The type of port or transceiver that each interface has, for those where the device says
     *
     * @return array<int, Media> By ifIndex
     */
    public function allMedia(): array
    {
        return Media::all($this->transport);
    }

    /**
     * The type of port or transceiver that an interface has, or null if the device does not say
     */
    public function media(int $ifIndex): ?Media
    {
        return Media::all($this->transport, $ifIndex)[$ifIndex] ?? null;
    }

    /**
     * Everything in the MIBs that we have classes for, using the names from the MIBs
     */
    public function mibs(): Mibs
    {
        return new Mibs($this->transport);
    }
}
