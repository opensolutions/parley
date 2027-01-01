<?php

declare(strict_types=1);

namespace Parley\Nagios;

use Parley\Eapi\Client as EapiClient;
use Parley\Network\Device;
use Parley\Snmp\Client as SnmpClient;
use Parley\Snmp\Security\Auth;
use Parley\Snmp\Security\AuthProtocol;
use Parley\Snmp\Security\Priv;
use Parley\Snmp\Security\PrivProtocol;

/**
 * Nothing is requested from the device here
 *
 * @internal
 */
final class Connector
{
    public static function connect(string $host, Credentials $credentials): Device
    {
        return $credentials->protocol() === 'eapi' ? self::eapi($host, $credentials) : self::snmp($host, $credentials);
    }

    /**
     * @param string $path A file for SNMP, or a directory for eAPI
     */
    public static function replay(string $path): Device
    {
        return match (true) {
            is_dir($path) => EapiClient::replay($path)->device(),
            is_file($path) => SnmpClient::replay($path)->device(),
            default => throw new UsageException("There is no recording $path"),
        };
    }

    private static function eapi(string $host, Credentials $credentials): Device
    {
        self::needs('curl');

        return EapiClient::https(
            $host,
            $credentials->require('user', 'eAPI'),
            $credentials->require('password', 'eAPI'),
            $credentials->port(443),
            $credentials->requestTimeout(20),
            $credentials->verify(),
        )->device();
    }

    private static function snmp(string $host, Credentials $credentials): Device
    {
        self::needs('snmp');
        $port = $credentials->port(161);
        $timeout = $credentials->requestTimeout(2);
        $version = $credentials->snmpVersion();

        if ($version !== '3') {
            $community = $credentials->require('community', "SNMP v$version");

            return ($version === '1' ? SnmpClient::v1(...) : SnmpClient::v2c(...))($host, $community, $port, $timeout)->device();
        }

        $auth = $credentials->get('auth-password');
        $priv = $credentials->get('priv-password');
        if ($auth === null && $priv !== null) {
            throw new UsageException('priv-password needs auth-password, as SNMP v3 does not have encryption without authentication');
        }

        return SnmpClient::v3(
            $host,
            $credentials->require('user', 'SNMP v3'),
            $auth === null ? null : new Auth(AuthProtocol::from(strtoupper($credentials->auth())), $auth),
            $priv === null ? null : new Priv(PrivProtocol::from(strtoupper($credentials->priv())), $priv),
            $port,
            $timeout,
        )->device();
    }

    private static function needs(string $extension): void
    {
        if (!extension_loaded($extension)) {
            throw new UsageException("PHP's $extension extension is not installed");
        }
    }
}
