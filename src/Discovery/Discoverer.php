<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Discovery;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Exception\NoSuchRowException;
use OpenSolutions\Snmp\Mib\IANAifTypeMib\IANAifType;
use OpenSolutions\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Snmp\Mib\SnmpFrameworkMib;
use OpenSolutions\Snmp\Mib\Snmpv2Mib;
use OpenSolutions\Snmp\Mib\Table;
use OpenSolutions\Snmp\Network\Engine;
use OpenSolutions\Snmp\Network\InterfaceKind;
use OpenSolutions\Snmp\Network\Media;
use OpenSolutions\Snmp\Network\System;
use OpenSolutions\Snmp\Network\Transceiver;
use OpenSolutions\Snmp\Transport\ReplayTransport;

/**
 * Finds out about a device, however its vendor has chosen to say it, for the classes in Network.
 *
 * Everything is only requested once.
 *
 * @internal
 */
final class Discoverer
{
    private const string JUNIPER = '1.3.6.1.4.1.2636.';

    /** @var array<string, mixed> */
    private array $found = [];

    public function __construct(private readonly Client $client)
    {
    }

    public function system(): System
    {
        return $this->once(__FUNCTION__, function () {
            $mib = new Snmpv2Mib($this->fetch(array_slice(Snmpv2Mib::OBJECTS, 0, 7)));

            return new System(
                $mib->sysName(),
                $mib->sysDescr(),
                $mib->sysObjectID(),
                $mib->sysUpTime(),
                $mib->sysContact(),
                $mib->sysLocation(),
                $mib->sysServices(),
            );
        });
    }

    public function engine(): Engine
    {
        return $this->once(__FUNCTION__, function () {
            $mib = new SnmpFrameworkMib($this->fetch(SnmpFrameworkMib::OBJECTS));

            return new Engine($mib->snmpEngineID(), $mib->snmpEngineBoots(), $mib->snmpEngineTime(), $mib->snmpEngineMaxMessageSize());
        });
    }

    /**
     * @return Table<IfEntry>
     */
    public function interfaces(): Table
    {
        return $this->once(__FUNCTION__, fn () => $this->client->mibs()->ifMib()->ifTable());
    }

    /**
     * @throws NoSuchRowException
     */
    public function interface(int $ifIndex): IfEntry
    {
        return $this->client->mibs()->ifMib()->ifEntry($ifIndex);
    }

    /**
     * @return array<string, int> The ifIndex by ifName and, if that is not also a name, ifDescr
     */
    public function names(): array
    {
        return $this->once(__FUNCTION__, function () {
            $names = $descriptions = [];
            foreach ($this->interfaces() as $ifIndex => $interface) {
                $names[$interface->name ?? ''] ??= $ifIndex;
                $descriptions[$interface->descr ?? ''] ??= $ifIndex;
            }
            $names += $descriptions;
            unset($names['']);

            return $names;
        });
    }

    /**
     * @return array<int, int> What each subinterface is part of, all by ifIndex
     */
    public function parents(): array
    {
        return $this->once(__FUNCTION__, function () {
            $parents = [];
            foreach ($this->interfaces() as $ifIndex => $interface) {
                if (preg_match('/^(.+)\.\d+$/', $interface->name ?? '', $m) === 1 && isset($this->names()[$m[1]])) {
                    $parents[$ifIndex] = $this->names()[$m[1]];
                }
            }

            return $parents;
        });
    }

    /**
     * @return array<int, list<int>> The members of each LAG, all by ifIndex
     */
    public function lags(): array
    {
        return $this->once(__FUNCTION__, fn () => Lags::find($this->client, $this));
    }

    public function kind(IfEntry $interface): InterfaceKind
    {
        $name = $interface->name ?? $interface->descr ?? '';

        return match (true) {
            isset($this->parents()[$interface->index]) => InterfaceKind::subinterface,

            in_array($interface->type, [
                IANAifType::ethernetCsmacd,
                IANAifType::iso88023Csmacd,
                IANAifType::fastEther,
                IANAifType::fastEtherFX,
                IANAifType::gigabitEthernet,
                // some say that an empty slot does not have a connector, but do list it as somewhere for a transceiver
            ], true) => $interface->connectorPresent !== false || isset($this->mauInterfaces()[$interface->index])
                ? InterfaceKind::physical
                : InterfaceKind::internal,

            $interface->type === IANAifType::ieee8023adLag => InterfaceKind::lag,
            $interface->type === IANAifType::softwareLoopback => InterfaceKind::loopback,

            in_array($interface->type, [IANAifType::l2vlan, IANAifType::l3ipvlan], true),
            preg_match('/^(vlan|vl|bvi|svi)[-_ ]?\d+$|^irb$/i', $name) === 1,
            preg_match('/^vlan\s*\d+/i', $interface->descr ?? '') === 1 => InterfaceKind::vlan,

            in_array($interface->type, [IANAifType::tunnel, IANAifType::mplsTunnel], true),
            preg_match('/^vxlan/i', $name) === 1 => InterfaceKind::tunnel,

            isset($this->lags()[$interface->index]) => InterfaceKind::lag,
            default => InterfaceKind::other,
        };
    }

    public function media(IfEntry $interface): ?Media
    {
        return $this->once("media $interface->index", function () use ($interface) {
            // devices either use MAU-MIB, for all of their ports, or not at all
            if ($this->mauInterfaces() !== []) {
                return isset($this->mauInterfaces()[$interface->index]) ? MauMedia::find($this->mau(), $interface->index) : null;
            }

            $module = $this->hardware()->modules()[$interface->index] ?? null;

            return $module === null ? null : new HardwareMedia($module);
        });
    }

    public function transceiver(IfEntry $interface): ?Transceiver
    {
        return $this->once("transceiver $interface->index", function () use ($interface) {
            if ($this->kind($interface) !== InterfaceKind::physical) {
                return null;
            }

            $module = $this->hardware()->modules()[$interface->index] ?? null;

            return $this->measured()[$interface->index] ?? ($module === null ? null : Hardware::transceiver($module));
        });
    }

    public function canHaveTransceiver(IfEntry $interface): ?bool
    {
        if ($this->kind($interface) !== InterfaceKind::physical) {
            return false;
        }

        // copper could be either fixed or a transceiver
        $media = $this->media($interface);
        if ($media !== null && preg_match('/BASE-(T|TX|T2|T4)\b/', $media->type ?? '') !== 1) {
            return true;
        }

        return $this->transceiver($interface) !== null ? true : null;
    }

    /**
     * @return array<int, Transceiver> Those which have measurements, by ifIndex
     */
    private function measured(): array
    {
        return $this->once(__FUNCTION__, function () {
            $objectId = $this->system()->objectId ?? '';

            return str_starts_with($objectId, self::JUNIPER)
                ? JuniperTransceivers::find($this->client, $this->hardware()->modules())
                : SensorTransceivers::find($this->client, $objectId, $this->hardware());
        });
    }

    private function hardware(): Hardware
    {
        return $this->once(__FUNCTION__, fn () => new Hardware($this->client, $this));
    }

    private function mau(): MauTables
    {
        return $this->once(__FUNCTION__, fn () => new MauTables($this->client));
    }

    /**
     * @return array<int, true> Those which are in MAU-MIB, by ifIndex
     */
    private function mauInterfaces(): array
    {
        return $this->once(__FUNCTION__, function () {
            $interfaces = [];
            foreach ($this->mau()->mau as $mau) {
                $interfaces[$mau->ifIndex] = true;
            }

            return $interfaces;
        });
    }

    /**
     * @template T
     * @param \Closure(): T $find
     * @return T
     */
    private function once(string $key, \Closure $find): mixed
    {
        if (!array_key_exists($key, $this->found)) {
            $this->found[$key] = $find();
        }

        return $this->found[$key];
    }

    /**
     * Request objects together rather than one by one
     *
     * @param array<string, string> $objects As in the OBJECTS constants of MIBs
     */
    private function fetch(array $objects): ReplayTransport
    {
        return new ReplayTransport($this->client->transport->get(array_map(fn (string $oid) => "$oid.0", array_values($objects))));
    }
}
