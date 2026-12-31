<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\SpanningTree;
use OpenSolutions\Parley\Network\StpInstance;
use OpenSolutions\Parley\Network\StpPort;
use OpenSolutions\Parley\Network\StpProtocol;
use OpenSolutions\Parley\Network\StpRole;
use OpenSolutions\Parley\Network\StpState;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Exception\ParleyException;
use OpenSolutions\Parley\Snmp\Mib\BridgeMib;
use OpenSolutions\Parley\Snmp\Mib\CiscoStpExtensionsMib\StpxSpanningTreeType;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VlanType;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VtpVlanState;
use OpenSolutions\Parley\Snmp\Mib\RstpMib\Dot1dStpVersion;
use OpenSolutions\Parley\Snmp\Transport\VlanTransport;

/**
 * BRIDGE-MIB has one spanning tree. Cisco have the roles of ports in all of them.
 *
 * @internal
 */
final class SpanningTrees
{
    private function __construct(private readonly Client $client, private readonly Discoverer $discoverer, private readonly Device $device)
    {
    }

    public static function find(Client $client, Discoverer $discoverer, Device $device): ?SpanningTree
    {
        // requested together
        $mib = new BridgeMib($client->fetch(BridgeMib::OBJECTS));
        $bridge = $mib->dot1dBaseBridgeAddress()?->__toString();

        $trees = new self($client, $discoverer, $device);
        $main = $trees->instance(0, null, $client, $mib, $discoverer->bridgePorts(), $bridge);

        [$protocol, $instances] = $discoverer->isFrom(Discoverer::CISCO) ? $trees->cisco($main, $bridge) : [null, []];

        // some say that they are the root when it is not running
        if ($main->ports === [] && $instances === []) {
            return null;
        }

        return new SpanningTree(
            $protocol ?? match ($client->mibs()->rstpMib()->dot1dStpVersion()) {
                Dot1dStpVersion::rstp => StpProtocol::Rstp,
                Dot1dStpVersion::stpCompatible => StpProtocol::Stp,
                null => null,
            },
            $bridge,
            $mib->dot1dStpPriority(),
            $main->root,
            $main->rootPriority,
            $main->rootCost,
            $main->rootPort,
            $mib->dot1dStpTopChanges(),
            $mib->dot1dStpTimeSinceTopologyChange() === null ? null : (int) $mib->dot1dStpTimeSinceTopologyChange()->seconds,
            $instances ?: [0 => $main],
        );
    }

    /**
     * What BRIDGE-MIB has
     *
     * @param list<int>|null $vlans
     * @param BridgeMib $mib With the values of those objects which are not in a table
     */
    private function instance(int $id, ?array $vlans, Client $client, BridgeMib $mib, BridgePorts $bridgePorts, ?string $bridge): StpInstance
    {
        [$root, $rootPriority] = self::bridgeId($mib->dot1dStpDesignatedRoot());
        $rootPort = $mib->dot1dStpRootPort();

        $ports = [];
        foreach ($client->mibs()->bridgeMib()->dot1dStpPortTable() as $number => $row) {
            $interface = $this->device->linked($bridgePorts->find($number) ?? 0);
            if ($interface === null) {
                continue;
            }

            $state = StpState::tryFrom($row->portState->name ?? '');
            $ports[$interface->ifIndex] = new StpPort(
                $interface,
                match (true) {
                    $state === StpState::Disabled => StpRole::Disabled,
                    $state === null || $state === StpState::Broken || $bridge === null => null,
                    $number === $rootPort => StpRole::Root,
                    $state !== StpState::Blocking => StpRole::Designated,
                    // the other end of the cable goes to this same device
                    self::bridgeId($row->portDesignatedBridge)[0] === $bridge => StpRole::Backup,
                    default => StpRole::Alternate,
                },
                $state,
                $row->portPathCost32 ?? $row->portPathCost,
            );
        }

        return new StpInstance(
            $id,
            $vlans,
            $ports,
            // only the root does not have a port to it
            $root === null || $rootPort === null ? null : $rootPort === 0,
            $root,
            $rootPriority,
            $mib->dot1dStpRootCost(),
            $rootPort > 0 ? $this->device->linked($bridgePorts->find($rootPort) ?? 0) : null,
        );
    }

    /**
     * @param StpInstance $main That of BRIDGE-MIB. With PVST, this is VLAN 1.
     * @return array{?StpProtocol, array<int, StpInstance>}
     */
    private function cisco(StpInstance $main, ?string $bridge): array
    {
        $mib = $this->client->mibs()->ciscoStpExtensionsMib();
        $type = $mib->stpxSpanningTreeType();
        $isMstp = $type === StpxSpanningTreeType::mst;

        // these are only with rapid spanning tree, by instance and then their number for the port
        $roles = [];
        foreach ($mib->stpxRSTPPortRoleTable()->valid() as $row) {
            $roles[$row->instanceIndex][$row->portIndex] = StpRole::tryFrom($row->value->name ?? '');
        }
        if ($type === StpxSpanningTreeType::pvstPlus) {
            foreach ($this->discoverer->vtpVlanTable()->valid() as $row) {
                if ($row->type === VlanType::ethernet && $row->state === VtpVlanState::operational) {
                    $roles[$row->index] ??= [];
                }
            }
        }
        ksort($roles);

        $mapped = $isMstp ? $mib->stpxSMSTInstanceTable() : null;
        $instances = [];
        $answers = true;
        foreach ($roles as $id => $of) {
            $bridgePorts = $this->discoverer->bridgePorts();
            $known = $id === ($isMstp ? 0 : 1) ? $main : null;

            // each VLAN has a copy of BRIDGE-MIB. With v3 they need to be in the device's config, and so may not answer.
            $transport = $this->client->transport;
            if ($known === null && !$isMstp && $answers && $transport instanceof VlanTransport && $this->discoverer->hasMibsForEachVlan()) {
                try {
                    $client = new Client($transport->forVlan($id));
                    $theirs = new BridgePorts($client, $this->discoverer);
                    $known = $this->instance($id, null, $client, new BridgeMib($client->fetch(BridgeMib::OBJECTS)), $theirs, $bridge);
                    $bridgePorts = $theirs;
                } catch (ParleyException) {
                    $answers = false; // do not wait for all of the others
                }
            }

            $ports = $known->ports ?? [];
            foreach ($of as $number => $role) {
                $interface = $this->device->linked($bridgePorts->find($number) ?? 0);
                if ($interface !== null) {
                    $port = $ports[$interface->ifIndex] ?? null;
                    $ports[$interface->ifIndex] = new StpPort($interface, $role, $port?->state, $port?->cost);
                }
            }
            ksort($ports);

            $row = $mapped?->row($id);
            $vlans = [...Bits::decode($row?->vlansMapped1k2k, 0), ...Bits::decode($row?->vlansMapped3k4k, 2048)];
            if ($ports !== []) {
                $instances[$id] = new StpInstance(
                    $id,
                    $isMstp ? ($vlans ?: null) : [$id],
                    $ports,
                    $known?->isRoot,
                    $known?->root,
                    $known?->rootPriority,
                    $known?->rootCost,
                    $known?->rootPort,
                );
            }
        }

        return [
            match ($type) {
                StpxSpanningTreeType::pvstPlus => StpProtocol::Pvst,
                StpxSpanningTreeType::rapidPvstPlus => StpProtocol::RapidPvst,
                StpxSpanningTreeType::mst => StpProtocol::Mstp,
                default => null,
            },
            $instances,
        ];
    }

    /**
     * @param string|null $id Two bytes of priority and then a MAC address. Some have this as text instead.
     * @return array{?string, ?int}
     */
    private static function bridgeId(?string $id): array
    {
        $id ??= '';

        if (preg_match('/^(\d+)\/((?:[0-9a-f]{2}:){5}[0-9a-f]{2})$/i', $id, $m) === 1) {
            return [strtolower($m[2]), (int) $m[1]]; // 32768/02:00:00:00:00:01
        }
        if (preg_match('/^[0-9a-f]{16}$/i', $id) === 1) {
            $id = (string) hex2bin($id);
        }

        return strlen($id) === 8 ? [Address::mac(substr($id, 2)), (int) hexdec(bin2hex(substr($id, 0, 2)))] : [null, null];
    }
}
