<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Bgp;
use Parley\Network\ConfigChange;
use Parley\Network\Device;
use Parley\Network\DeviceSource;
use Parley\Network\Health;
use Parley\Network\InterfaceKind;
use Parley\Network\Isis;
use Parley\Network\Lacp;
use Parley\Network\MacTableEntry;
use Parley\Network\Media;
use Parley\Network\Mlag;
use Parley\Network\NetworkInterface;
use Parley\Network\Ospf;
use Parley\Network\Platform;
use Parley\Network\Queue;
use Parley\Network\Reading;
use Parley\Network\RouteCount;
use Parley\Network\SpanningTree;
use Parley\Network\Stack;
use Parley\Network\System;
use Parley\Network\Transceiver;
use Parley\Snmp\Client;
use Parley\Snmp\Exception\NoSuchRowException;
use Parley\Snmp\Mib\CiscoVtpMib\VtpVlanEntry;
use Parley\Snmp\Mib\EntitySensorMib\EntPhySensorEntry;
use Parley\Snmp\Mib\ExtremePortMib\ExtremePortCongestionStatsEntry;
use Parley\Snmp\Mib\ExtremeVlanMib\ExtremeVlanIfEntry;
use Parley\Snmp\Mib\HostResourcesMib\HrStorageEntry;
use Parley\Snmp\Mib\IANAifTypeMib\IANAifType;
use Parley\Snmp\Mib\IfMib\IfEntry;
use Parley\Snmp\Mib\OspfMib\OspfIfEntry;
use Parley\Snmp\Mib\QBridgeMib\Dot1qVlanCurrentEntry;
use Parley\Snmp\Mib\SnmpFrameworkMib;
use Parley\Snmp\Mib\Snmpv2Mib;
use Parley\Snmp\Mib\Table;
use Parley\Snmp\Type\TimeTicks;

/**
 * Finds out about a device, however its vendor has chosen to say it, using SNMP.
 *
 * Everything is only requested once.
 *
 * @internal
 */
final class Discoverer implements DeviceSource
{
    public const string ARISTA = '1.3.6.1.4.1.30065.';
    public const string CISCO = '1.3.6.1.4.1.9.';
    public const string EXTREME = '1.3.6.1.4.1.1916.';
    public const string FOUNDRY = '1.3.6.1.4.1.1991.';
    public const string HUAWEI = '1.3.6.1.4.1.2011.';
    public const string JUNIPER = '1.3.6.1.4.1.2636.';
    public const string MIKROTIK = '1.3.6.1.4.1.14988.';
    public const string NOKIA = '1.3.6.1.4.1.6527.';

    /** In seconds. It is 32 bits of hundredths of a second. */
    private const float UPTIME_WRAP = 2 ** 32 / 100;

    /** They do not start at quite the same time, in seconds, and can drift apart: one that we have seen did by two hours in four years */
    private const int UPTIME_TOLERANCE = 3600;
    private const float UPTIME_DRIFT = 0.0002;

    /** @var array<string, mixed> */
    private array $found = [];

    /** When we got the uptime, as a Unix time */
    private float $systemAskedAt = 0;

    /** In seconds. See Engine::$time. */
    private ?int $engineTime = null;

    public function __construct(private readonly Client $client)
    {
    }

    public function system(): System
    {
        return $this->once(__FUNCTION__, function () {
            $mib = $this->systemMib();
            $uptime = $mib->sysUpTime();

            return new System(
                $mib->sysName(),
                $mib->sysDescr(),
                $uptime === null ? null : self::uptime((int) $uptime->seconds, $this->engineTime),
                $mib->sysContact(),
                $mib->sysLocation(),
            );
        });
    }

    /**
     * sysUpTime starts again from zero after 497 days. The engine's time does not, but is only the same thing if the two agree other than
     * for that.
     */
    private static function uptime(int $seconds, ?int $engineTime): int
    {
        $wraps = (int) round((($engineTime ?? 0) - $seconds) / self::UPTIME_WRAP);

        $difference = abs($seconds + $wraps * self::UPTIME_WRAP - $engineTime);

        return $wraps > 0 && $difference < self::UPTIME_TOLERANCE + self::UPTIME_DRIFT * $engineTime ? (int) $engineTime : $seconds;
    }

    public function platform(): Platform
    {
        return $this->once(__FUNCTION__, fn () => Platforms::find($this->client, $this->hardware(), $this->system()->description ?? '', $this->objectId()));
    }

    /** The vendor's OID for this type of device */
    public function objectId(): string
    {
        return $this->systemMib()->sysObjectID() ?? '';
    }

    /**
     * @param string $vendor One of the constants
     */
    public function isFrom(string $vendor): bool
    {
        return str_starts_with($this->objectId(), $vendor);
    }

    /**
     * Whether this is a Cisco with a copy of some MIBs for each VLAN. See VlanTransport. Their other products do not have this and,
     * as it needs another community, would not answer.
     */
    public function hasMibsForEachVlan(): bool
    {
        return $this->isFrom(self::CISCO) && preg_match('/\bCisco (NX-OS|IOS(?! XR)|Internetwork Operating System)/i', $this->system()->description ?? '') === 1;
    }

    /**
     * When something happened, given what sysUpTime was then
     */
    public function time(?TimeTicks $then): ?\DateTimeImmutable
    {
        $uptime = $this->systemMib()->sysUpTime();

        // zero is anything before the agent started
        if ($then === null || $then->ticks === 0 || $uptime === null) {
            return null;
        }

        $time = $this->systemAskedAt - $uptime->seconds + $then->seconds;

        // if this is in the future then the uptime has wrapped since
        if ($time > microtime(true) + 1) {
            $time -= 2 ** 32 / 100;
        }

        // a date made from a Unix time is otherwise always in UTC
        return new \DateTimeImmutable('@' . (int) round($time))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    /**
     * @return Table<IfEntry>
     */
    public function ifTable(): Table
    {
        return $this->once(__FUNCTION__, fn () => $this->client->mibs()->ifMib()->ifTable());
    }

    public function interfaces(Device $device): array
    {
        $interfaces = [];
        foreach ($this->ifTable() as $ifIndex => $interface) {
            $interfaces[$ifIndex] = new SnmpInterface($device, $this, $interface);
        }

        return $interfaces;
    }

    public function interface(Device $device, int $ifIndex): ?NetworkInterface
    {
        try {
            $readAt = microtime(true);

            return new SnmpInterface($device, $this, $this->client->mibs()->ifMib()->ifEntry($ifIndex), $readAt);
        } catch (NoSuchRowException) {
            return null;
        }
    }

    /**
     * @return array<string, int> The ifIndex by ifName and, if that is not also a name, ifDescr
     */
    public function names(): array
    {
        return $this->once(__FUNCTION__, function () {
            $names = $descriptions = [];
            foreach ($this->ifTable() as $ifIndex => $interface) {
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
            foreach ($this->ifTable() as $ifIndex => $interface) {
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

    public function unattached(): array
    {
        return $this->once(__FUNCTION__, fn () => Lags::unattached($this->client, $this->parents()));
    }

    public function neighbours(): array
    {
        return $this->once(__FUNCTION__, fn () => Neighbours::find($this->client, $this));
    }

    public function vlans(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => Vlans::find($this->client, $this, $device));
    }

    public function macTable(Device $device, ?int $vlan = null): array
    {
        $all = $this->found['macTable '] ?? null;
        // if we already have them all then there is no need to ask again, unless there are some that may or may not be in this VLAN
        if ($vlan !== null && $all !== null && !array_any($all, fn (MacTableEntry $entry) => $entry->vlan === null)) {
            return array_values(array_filter($all, fn (MacTableEntry $entry) => $entry->vlan === $vlan));
        }

        return $this->once("macTable $vlan", fn () => MacTable::find($this->client, $this, $device, $vlan));
    }

    public function arpTable(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => IpAddresses::arp($this->client, $device));
    }

    public function ipAddresses(): array
    {
        return $this->once(__FUNCTION__, fn () => IpAddresses::find($this->client));
    }

    public function spanningTree(Device $device): ?SpanningTree
    {
        return $this->once(__FUNCTION__, fn () => SpanningTrees::find($this->client, $this, $device));
    }

    public function health(): Health
    {
        return $this->once(__FUNCTION__, fn () => HealthReport::find($this->client, $this));
    }

    public function lastConfigChange(): ?ConfigChange
    {
        return $this->once(__FUNCTION__, fn () => ConfigChanges::last($this->client, $this));
    }

    /**
     * @return array<int, Lacp> By ifIndex
     */
    public function lacp(): array
    {
        return $this->once(__FUNCTION__, fn () => Lags::lacp($this->client, $this->parents()));
    }

    /**
     * @return array<int, list<Queue>> By ifIndex
     */
    public function queues(): array
    {
        return $this->once(__FUNCTION__, fn () => Queues::find($this->client, $this));
    }

    public function portDetails(): PortDetails
    {
        return $this->once(__FUNCTION__, fn () => new PortDetails($this->client, $this));
    }

    /**
     * When the counters of all interfaces were requested, as a Unix time. This has to be called just before the first of them is.
     */
    public function countersReadAt(): float
    {
        return $this->once(__FUNCTION__, fn () => microtime(true));
    }

    /**
     * As a Unix time
     */
    public function startedAt(): ?float
    {
        $uptime = $this->systemMib()->sysUpTime();

        return $uptime === null ? null : $this->systemAskedAt - $uptime->seconds;
    }

    public function bgp(): ?Bgp
    {
        return $this->once(__FUNCTION__, fn () => BgpSessions::find($this->client, $this));
    }

    /**
     * @return Table<HrStorageEntry> Memory and disks
     */
    public function storage(): Table
    {
        return $this->once(__FUNCTION__, fn () => $this->client->mibs()->hostResourcesMib()->hrStorageTable());
    }

    public function inventory(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => Inventory::find($this->client, $this, $device));
    }

    public function ospf(Device $device): ?Ospf
    {
        return $this->once(__FUNCTION__, fn () => RoutingProtocols::ospf($this->client, $this, $device));
    }

    /**
     * @return Table<OspfIfEntry>
     */
    public function ospfInterfaces(): Table
    {
        return $this->once(__FUNCTION__, fn () => $this->client->mibs()->ospfMib()->ospfIfTable());
    }

    public function isis(Device $device): ?Isis
    {
        return $this->once(__FUNCTION__, fn () => RoutingProtocols::isis($this->client, $this, $device));
    }

    public function bfdSessions(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => RoutingProtocols::bfd($this->client, $this, $device));
    }

    public function virtualRouters(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => VirtualRouters::find($this->client, $this, $device));
    }

    public function stack(): ?Stack
    {
        return $this->once(__FUNCTION__, fn () => Stacks::find($this->client, $this));
    }

    public function mlag(Device $device): ?Mlag
    {
        return $this->once(__FUNCTION__, fn () => Mlags::find($this->client, $this, $device));
    }

    public function routeCount(): ?RouteCount
    {
        return $this->once(__FUNCTION__, fn () => RoutingProtocols::routes($this->client));
    }

    public function kind(IfEntry $interface): InterfaceKind
    {
        $name = $interface->name ?? $interface->descr ?? '';

        return match (true) {
            isset($this->parents()[$interface->index]) => InterfaceKind::Subinterface,

            in_array($interface->type, [
                IANAifType::ethernetCsmacd,
                IANAifType::iso88023Csmacd,
                IANAifType::fastEther,
                IANAifType::fastEtherFX,
                IANAifType::gigabitEthernet,
                // some say that an empty slot does not have a connector, but do list it as somewhere for a transceiver
            ], true) => $interface->connectorPresent !== false || isset($this->mauInterfaces()[$interface->index])
                ? InterfaceKind::Physical
                : InterfaceKind::Internal,

            $interface->type === IANAifType::ieee8023adLag => InterfaceKind::Lag,
            $interface->type === IANAifType::softwareLoopback => InterfaceKind::Loopback,
            // RouterOS
            $interface->type === IANAifType::other && $name === 'lo' => InterfaceKind::Loopback,

            in_array($interface->type, [IANAifType::l2vlan, IANAifType::l3ipvlan], true),
            preg_match('/^(vlan|vl|bvi|svi)[-_ ]?\d+$|^irb$/i', $name) === 1,
            preg_match('/^vlan\s*\d+/i', $interface->descr ?? '') === 1 => InterfaceKind::Vlan,

            in_array($interface->type, [IANAifType::tunnel, IANAifType::mplsTunnel], true),
            preg_match('/^vxlan/i', $name) === 1 => InterfaceKind::Tunnel,

            isset($this->lags()[$interface->index]) => InterfaceKind::Lag,
            default => InterfaceKind::Other,
        };
    }

    /**
     * @return int|numeric-string|null
     */
    public function outDiscards(IfEntry $interface): int|string|null
    {
        // Extreme count what they drop due to congestion separately
        return $this->congestion()?->row($interface->index)->pkts ?? $interface->outDiscards;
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
            if ($this->kind($interface) !== InterfaceKind::Physical) {
                return null;
            }

            $module = $this->hardware()->modules()[$interface->index] ?? null;

            return $this->measured()[$interface->index] ?? ($module === null ? null : Hardware::transceiver($module));
        });
    }

    public function canHaveTransceiver(IfEntry $interface): ?bool
    {
        if ($this->kind($interface) !== InterfaceKind::Physical) {
            return false;
        }

        if ($this->isFrom(self::MIKROTIK)) {
            return array_key_exists($interface->index, $this->mikrotikTransceivers()) ?: null;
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
            return match (true) {
                $this->isFrom(self::JUNIPER) => JuniperTransceivers::find($this->client, $this->hardware()->modules()),
                $this->isFrom(self::NOKIA) => NokiaTransceivers::find($this->client, $this->names()),
                $this->isFrom(self::HUAWEI) => HuaweiTransceivers::find($this->client, $this->hardware()),
                $this->isFrom(self::MIKROTIK) => array_filter($this->mikrotikTransceivers()),
                default => [],
            } ?: SensorTransceivers::find($this->sensors(), $this->hardware());
        });
    }

    /**
     * @return array<int, Transceiver|null> By ifIndex, including those which are empty
     */
    private function mikrotikTransceivers(): array
    {
        return $this->once(__FUNCTION__, fn () => MikrotikTransceivers::find($this->client, $this->names()));
    }

    /**
     * @return Table<ExtremePortCongestionStatsEntry>|null
     */
    private function congestion(): ?Table
    {
        return $this->once(__FUNCTION__, fn () => $this->isFrom(self::EXTREME)
            ? $this->client->mibs()->extremePortMib()->extremePortCongestionStatsTable()
            : null);
    }

    /**
     * Just the objects about the system, requested together
     */
    private function systemMib(): Snmpv2Mib
    {
        return $this->once(__FUNCTION__, function () {
            $engineTime = SnmpFrameworkMib::OBJECTS['snmpEngineTime'];
            $objects = $this->client->fetch([...array_slice(Snmpv2Mib::OBJECTS, 0, 7), 'snmpEngineTime' => $engineTime]);
            $this->systemAskedAt = microtime(true);
            $this->engineTime = new SnmpFrameworkMib($objects)->snmpEngineTime();

            return new Snmpv2Mib($objects);
        });
    }

    /**
     * @return array<int, \Closure(string): ?Reading> See SensorTransceivers
     */
    public function sensors(): array
    {
        return $this->once(__FUNCTION__, fn () => SensorTransceivers::values($this->client, $this->objectId(), $this->sensorTable()));
    }

    /**
     * @return Table<EntPhySensorEntry>
     */
    public function sensorTable(): Table
    {
        return $this->once(__FUNCTION__, fn () => $this->client->mibs()->entitySensorMib()->entPhySensorTable());
    }

    /**
     * @return Table<Dot1qVlanCurrentEntry>
     */
    public function vlanTable(): Table
    {
        return $this->once(__FUNCTION__, fn () => $this->client->mibs()->qBridgeMib()->dot1qVlanCurrentTable());
    }

    /**
     * @return array<int, array{id: int, name: ?string, table: int}> See Vlans
     */
    public function juniperVlans(): array
    {
        return $this->once(__FUNCTION__, fn () => Vlans::juniper($this->client));
    }

    /**
     * @return Table<ExtremeVlanIfEntry> By ifIndex
     */
    public function extremeVlanTable(): Table
    {
        return $this->once(__FUNCTION__, fn () => $this->client->mibs()->extremeVlanMib()->extremeVlanIfTable());
    }

    /**
     * @return Table<VtpVlanEntry> Cisco's
     */
    public function vtpVlanTable(): Table
    {
        return $this->once(__FUNCTION__, fn () => $this->client->mibs()->ciscoVtpMib()->vtpVlanTable());
    }

    public function bridgePorts(): BridgePorts
    {
        return $this->once(__FUNCTION__, fn () => new BridgePorts($this->client, $this));
    }

    public function hardware(): Hardware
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
}
