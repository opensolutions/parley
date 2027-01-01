<?php

declare(strict_types=1);

namespace Parley\Eapi\Discovery;

use Parley\Eapi\Transport\Transport;
use Parley\Network\Bgp;
use Parley\Network\ConfigChange;
use Parley\Network\Device;
use Parley\Network\DeviceSource;
use Parley\Network\Health;
use Parley\Network\Isis;
use Parley\Network\Lacp;
use Parley\Network\MacTableEntry;
use Parley\Network\Media;
use Parley\Network\Mlag;
use Parley\Network\NetworkInterface;
use Parley\Network\Ospf;
use Parley\Network\Platform;
use Parley\Network\Queue;
use Parley\Network\RouteCount;
use Parley\Network\SpanningTree;
use Parley\Network\Stack;
use Parley\Network\System;
use Parley\Network\Transceiver;

/**
 * Finds out about a device using eAPI
 *
 * @internal
 */
final class Discoverer implements DeviceSource
{
    private readonly Commands $commands;

    /** @var array<string, mixed> */
    private array $found = [];

    public function __construct(Transport $transport)
    {
        $this->commands = new Commands($transport);
    }

    public function system(): System
    {
        return $this->once(__FUNCTION__, function () {
            $version = $this->version();
            $platform = $this->platform();

            return new System(
                $this->commands->run('show hostname')['fqdn'] ?? null,
                // as it says itself with SNMP
                "Arista Networks EOS version $platform->osVersion running on an Arista Networks $platform->model",
                isset($version['uptime']) ? (int) $version['uptime'] : null,
                null,
                null,
            );
        });
    }

    public function platform(): Platform
    {
        return $this->once(__FUNCTION__, function () {
            $version = $this->version();
            // the end of this is only which way its fans blow, which it leaves out elsewhere
            $model = preg_replace('/-[FR]$/', '', $version['modelName'] ?? '') ?: null;

            return new Platform('Arista', $model, 'EOS', $version['version'] ?? null, null, ($version['serialNumber'] ?? '') ?: null);
        });
    }

    public function interfaces(Device $device): array
    {
        $interfaces = [];
        foreach ($this->names() as $name => $ifIndex) {
            $interfaces[$ifIndex] = new EapiInterface($device, $this, $ifIndex, (string) $name, $this->output()[$name]);
        }
        ksort($interfaces);

        return $interfaces;
    }

    public function interface(Device $device, int $ifIndex): ?NetworkInterface
    {
        $name = array_search($ifIndex, $this->names(), true);

        return $name === false ? null : new EapiInterface($device, $this, $ifIndex, $name, $this->output()[$name]);
    }

    /**
     * EOS has the same numbers as with SNMP, and this does not need SNMP to be in its config
     */
    public function names(): array
    {
        return $this->once(__FUNCTION__, function () {
            $known = $this->commands->run('show snmp mib ifmib ifindex')['ifIndex'] ?? [];

            $names = [];
            foreach (array_keys($this->output()) as $name) {
                $names[$name] = $known[$name] ?? null;
            }

            // anything which is too new to have one still has to have a number, and theirs are never negative
            $next = -1;
            foreach ($names as $name => $ifIndex) {
                $names[$name] = $ifIndex ?? $next--;
            }

            return $names;
        });
    }

    public function parents(): array
    {
        return $this->once(__FUNCTION__, function () {
            $parents = [];
            foreach ($this->names() as $name => $ifIndex) {
                if (preg_match('/^(.+)\.\d+$/', $name, $m) === 1 && isset($this->names()[$m[1]])) {
                    $parents[$ifIndex] = $this->names()[$m[1]];
                }
            }

            return $parents;
        });
    }

    public function lags(): array
    {
        return $this->once(__FUNCTION__, fn () => Lags::members($this->commands, $this));
    }

    public function unattached(): array
    {
        return $this->once(__FUNCTION__, fn () => Lags::unattached($this->commands, $this));
    }

    /**
     * @return array<int, Lacp> By ifIndex
     */
    public function lacp(): array
    {
        return $this->once(__FUNCTION__, fn () => Lags::lacp($this->commands, $this));
    }

    public function neighbours(): array
    {
        return $this->once(__FUNCTION__, fn () => Neighbours::find($this->commands, $this));
    }

    public function vlans(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => Switching::vlans($this->commands, $this, $device));
    }

    public function macTable(Device $device, ?int $vlan = null): array
    {
        $all = $this->once(__FUNCTION__, fn () => Switching::macTable($this->commands, $this, $device));

        return $vlan === null ? $all : array_values(array_filter($all, fn (MacTableEntry $entry) => $entry->vlan === $vlan));
    }

    public function spanningTree(Device $device): ?SpanningTree
    {
        return $this->once(__FUNCTION__, fn () => SpanningTrees::find($this->commands, $this, $device));
    }

    public function arpTable(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => Routing::arp($this->commands, $this, $device));
    }

    public function ipAddresses(): array
    {
        return $this->once(__FUNCTION__, fn () => Routing::addresses($this->commands, $this, $this->output()));
    }

    public function bgp(): ?Bgp
    {
        return $this->once(__FUNCTION__, fn () => Routing::bgp($this->commands));
    }

    public function health(): Health
    {
        return $this->once(__FUNCTION__, fn () => HealthReport::find($this->commands));
    }

    public function inventory(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => Inventory::find($this->commands, $this, $device));
    }

    public function ospf(Device $device): ?Ospf
    {
        return $this->once(__FUNCTION__, fn () => RoutingProtocols::ospf($this->commands, $this, $device));
    }

    public function isis(Device $device): ?Isis
    {
        return $this->once(__FUNCTION__, fn () => RoutingProtocols::isis($this->commands, $this, $device));
    }

    public function bfdSessions(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => RoutingProtocols::bfd($this->commands, $this, $device));
    }

    public function virtualRouters(Device $device): array
    {
        return $this->once(__FUNCTION__, fn () => RoutingProtocols::virtualRouters($this->commands, $this, $device));
    }

    /** Arista does not have these */
    public function stack(): ?Stack
    {
        return null;
    }

    public function mlag(Device $device): ?Mlag
    {
        return $this->once(__FUNCTION__, fn () => Mlags::find($this->commands, $this, $device));
    }

    public function routeCount(): ?RouteCount
    {
        return $this->once(__FUNCTION__, fn () => RoutingProtocols::routes($this->commands));
    }

    /** There is no command with just this */
    public function lastConfigChange(): ?ConfigChange
    {
        return null;
    }

    /**
     * @return array<int, Transceiver> By ifIndex
     */
    public function transceivers(): array
    {
        return $this->once(__FUNCTION__, fn () => Transceivers::find($this->commands, $this->names()));
    }

    public function media(string $name): ?Media
    {
        $status = $this->commands->run('show interfaces status')['interfaceStatuses'][$name] ?? null;

        return $status === null || !str_starts_with($name, 'Ethernet') ? null : new EapiMedia($status);
    }

    /**
     * @return array<int, list<Queue>> By ifIndex
     */
    public function queues(): array
    {
        return $this->once(__FUNCTION__, fn () => Queues::find($this->commands, $this->names()));
    }

    public function errorDisabledReason(string $name): ?string
    {
        $causes = $this->commands->run('show interfaces status errdisabled')['interfaceStatuses'][$name]['causes'] ?? [];

        return $causes === [] ? null : implode(', ', $causes);
    }

    /** As a Unix time, by the device's own clock */
    public function startedAt(): ?float
    {
        return $this->version()['bootupTimestamp'] ?? null;
    }

    /**
     * Short names are also used in some places. For example: Et1/1, Po1, Vx1
     */
    public function ifIndex(string $name): ?int
    {
        if (!isset($this->names()[$name]) && preg_match('/^(Et|Po|Vx|Vl|Ma|Lo|Tu)(\d.*)$/', $name, $m) === 1) {
            $name = ['Et' => 'Ethernet', 'Po' => 'Port-Channel', 'Vx' => 'Vxlan', 'Vl' => 'Vlan', 'Ma' => 'Management', 'Lo' => 'Loopback', 'Tu' => 'Tunnel'][$m[1]] . $m[2];
        }

        return $this->names()[$name] ?? null;
    }

    /**
     * Theirs can be as in 001b.2c3d.4e5f
     *
     * @return string As in 00:1b:2c:3d:4e:5f
     */
    public static function mac(string $mac): string
    {
        return implode(':', str_split(strtolower(str_replace(['.', ':', '-'], '', $mac)), 2));
    }

    /**
     * @return array<string, mixed>
     */
    private function version(): array
    {
        return $this->commands->run('show version');
    }

    /**
     * @return array<string, array<string, mixed>> By name
     */
    private function output(): array
    {
        return $this->commands->run('show interfaces')['interfaces'] ?? [];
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
