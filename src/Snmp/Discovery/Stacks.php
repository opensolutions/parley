<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Stack;
use Parley\Network\StackMember;
use Parley\Network\StackPort;
use Parley\Network\StackRole;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\CiscoStackwiseMib\CswStackPortOperStatus;
use Parley\Snmp\Mib\JuniperVirtualchassisMib\JnxVirtualChassisPortAdminStatus;
use Parley\Snmp\Mib\JuniperVirtualchassisMib\JnxVirtualChassisPortOperStatus;

/**
 * Juniper's Virtual Chassis and Cisco's StackWise, including StackWise Virtual
 *
 * @internal
 */
final class Stacks
{
    private const array ROLES = [
        'master' => StackRole::Primary,
        'backup' => StackRole::Backup,
        'standby' => StackRole::Backup,
        'linecard' => StackRole::Member,
        'member' => StackRole::Member,
    ];

    public static function find(Client $client, Discoverer $discoverer): ?Stack
    {
        $stack = match (true) {
            $discoverer->isFrom(Discoverer::JUNIPER) => self::juniper($client),
            $discoverer->isFrom(Discoverer::CISCO) => self::cisco($client, $discoverer),
            default => null,
        };

        // a switch which could be in a stack, but is not, says that it is one of its own
        return $stack === null || count($stack->members) < 2 ? null : $stack;
    }

    private static function juniper(Client $client): Stack
    {
        $mib = $client->mibs()->juniperVirtualchassisMib();

        $members = [];
        foreach ($mib->jnxVirtualChassisMemberTable()->valid('role') as $id => $row) {
            $members[(int) $id] = new StackMember(
                (int) $id,
                self::ROLES[$row->role->name ?? ''] ?? null,
                model: Hardware::text($row->model),
                serialNumber: Hardware::text($row->serialnumber),
                macAddress: $row->macAddBase === null ? null : (string) $row->macAddBase,
                osVersion: Hardware::text($row->swVersion),
                priority: $row->priority,
            );
        }

        $ports = [];
        foreach (count($members) < 2 ? [] : $mib->jnxVirtualChassisPortTable()->valid('portOperStatus') as $row) {
            $ports[] = new StackPort(
                $row->portName,
                $row->fpcId,
                $row->portOperStatus === JnxVirtualChassisPortOperStatus::up,
                match ($row->portAdminStatus) {
                    JnxVirtualChassisPortAdminStatus::up => true,
                    JnxVirtualChassisPortAdminStatus::down => false,
                    default => null,
                },
            );
        }

        return new Stack($members, $ports);
    }

    private static function cisco(Client $client, Discoverer $discoverer): Stack
    {
        $mib = $client->mibs()->ciscoStackwiseMib();

        $members = [];
        foreach ($mib->cswSwitchInfoTable()->valid('state') as $index => $row) {
            $part = $discoverer->hardware()->parts->row($index);
            // zero is that it is not there, and has no number yet
            $id = $row->numCurrent ?: count($members) + 1;
            $members[$id] = new StackMember(
                $id,
                self::ROLES[$row->role->name ?? ''] ?? null,
                $row->state?->name === 'ready',
                $row->state?->name,
                Hardware::text($part->modelName),
                Hardware::text($part->serialNum),
                $row->macAddress === null ? null : (string) $row->macAddress,
                Hardware::text($part->softwareRev),
                $row->swPriority,
            );
        }
        ksort($members);

        $ports = [];
        if (count($members) > 1) {
            $names = array_flip($discoverer->names());
            foreach ($mib->cswStackPortInfoTable()->valid('operStatus') as $ifIndex => $row) {
                $ports[] = new StackPort(
                    (string) ($names[$ifIndex] ?? $ifIndex),
                    null,
                    $row->operStatus === CswStackPortOperStatus::up,
                    $row->operStatus === CswStackPortOperStatus::forcedDown ? false : null,
                );
            }
        }

        return new Stack($members, $ports);
    }
}
