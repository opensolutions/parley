<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Discovery;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Exception\SnmpException;
use OpenSolutions\Snmp\Mib\BridgeMib;
use OpenSolutions\Snmp\Mib\CiscoStpExtensionsMib\StpxSpanningTreeType;
use OpenSolutions\Snmp\Mib\RstpMib\Dot1dStpVersion;
use OpenSolutions\Snmp\Network\Device;
use OpenSolutions\Snmp\Network\SpanningTree;
use OpenSolutions\Snmp\Network\StpInstance;
use OpenSolutions\Snmp\Network\StpPort;
use OpenSolutions\Snmp\Network\StpProtocol;
use OpenSolutions\Snmp\Network\StpRole;
use OpenSolutions\Snmp\Network\StpState;
use OpenSolutions\Snmp\Transport\VlanTransport;

/**
 * BRIDGE-MIB has one spanning tree. Cisco have the roles of ports in all of them.
 *
 * @internal
 */
final class SpanningTrees
{
    public static function find(Client $client, Discoverer $discoverer, Device $device): ?SpanningTree
    {
        // requested together
        $mib = new BridgeMib($client->fetch(BridgeMib::OBJECTS));
        [$root, $rootPriority] = self::bridgeId($mib->dot1dStpDesignatedRoot());
        $states = $client->mibs()->bridgeMib()->dot1dStpPortTable();
        if ($root === null && count($states) === 0) {
            return null;
        }

        $bridge = $mib->dot1dBaseBridgeAddress();
        $rootPort = $mib->dot1dStpRootPort();
        $bridgePorts = $discoverer->bridgePorts();

        $ports = [];
        foreach ($states as $number => $row) {
            $interface = $device->linked($bridgePorts->find($number) ?? 0);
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
                    self::bridgeId($row->portDesignatedBridge)[0] === (string) $bridge => StpRole::Backup,
                    default => StpRole::Alternate,
                },
                $state,
                $row->portPathCost32 ?? $row->portPathCost,
            );
        }

        [$protocol, $instances] = $discoverer->isFrom(Discoverer::CISCO)
            ? self::cisco($client, $discoverer, $device, $ports)
            : [null, []];

        // some say that they are the root when it is not running
        if ($ports === [] && $instances === []) {
            return null;
        }

        return new SpanningTree(
            $protocol ?? match ($client->mibs()->rstpMib()->dot1dStpVersion()) {
                Dot1dStpVersion::rstp => StpProtocol::Rstp,
                Dot1dStpVersion::stpCompatible => StpProtocol::Stp,
                null => null,
            },
            $bridge === null ? null : (string) $bridge,
            $mib->dot1dStpPriority(),
            $root,
            $rootPriority,
            $mib->dot1dStpRootCost(),
            $rootPort > 0 ? $device->linked($bridgePorts->find($rootPort) ?? 0) : null,
            $mib->dot1dStpTopChanges(),
            $mib->dot1dStpTimeSinceTopologyChange() === null ? null : (int) $mib->dot1dStpTimeSinceTopologyChange()->seconds,
            $instances ?: [0 => new StpInstance(0, null, $ports)],
        );
    }

    /**
     * @param array<int, StpPort> $main Those of BRIDGE-MIB, by ifIndex
     * @return array{?StpProtocol, array<int, StpInstance>}
     */
    private static function cisco(Client $client, Discoverer $discoverer, Device $device, array $main): array
    {
        $bridgePorts = $discoverer->bridgePorts();
        $mib = $client->mibs()->ciscoStpExtensionsMib();
        $type = $mib->stpxSpanningTreeType();
        $isMstp = $type === StpxSpanningTreeType::mst;

        // BRIDGE-MIB only has those ports which are in VLAN 1, unless asked about another
        $others = [];
        $find = function (int $vlan, int $port) use ($client, $discoverer, $bridgePorts, $isMstp, &$others): ?int {
            $ifIndex = $bridgePorts->find($port);
            if ($ifIndex !== null || $isMstp || !$discoverer->hasMibsForEachVlan() || !$client->transport instanceof VlanTransport) {
                return $ifIndex;
            }

            try {
                return ($others[$vlan] ??= new BridgePorts(new Client($client->transport->forVlan($vlan)), $discoverer))->find($port);
            } catch (SnmpException) {
                return null; // v3 needs this to be in the device's config
            }
        };

        $ports = [];
        foreach ($mib->stpxRSTPPortRoleTable()->valid() as $row) {
            $interface = $device->linked($find($row->instanceIndex, $row->portIndex) ?? 0);
            if ($interface !== null) {
                // BRIDGE-MIB is about just the one instance, and so we do not have the state of ports in the others
                $known = $row->instanceIndex === ($isMstp ? 0 : 1) ? $main[$interface->ifIndex] ?? null : null;
                $ports[$row->instanceIndex][$interface->ifIndex] = new StpPort(
                    $interface,
                    StpRole::tryFrom($row->value->name ?? ''),
                    $known?->state,
                    $known?->cost,
                );
            }
        }
        // there are only roles with rapid spanning tree
        if ($ports === [] && $type === StpxSpanningTreeType::pvstPlus && $main !== []) {
            $ports = [1 => $main];
        }
        ksort($ports);

        $mapped = $isMstp ? $mib->stpxSMSTInstanceTable() : null;
        $instances = [];
        foreach ($ports as $id => $of) {
            $row = $mapped?->row($id);
            $vlans = [...Bits::decode($row?->vlansMapped1k2k, 0), ...Bits::decode($row?->vlansMapped3k4k, 2048)];
            $instances[$id] = new StpInstance($id, $isMstp ? ($vlans ?: null) : [$id], $of);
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
