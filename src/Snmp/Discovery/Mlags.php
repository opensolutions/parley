<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Device;
use Parley\Network\Mlag;
use Parley\Network\MlagInterface;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\CiscoVpcMib\CVpcPeerKeepAliveStatus;
use Parley\Snmp\Mib\CiscoVpcMib\CVpcStatusHostLinkConsistencyStatus;
use Parley\Snmp\Mib\CiscoVpcMib\CVpcStatusHostLinkStatus;

/**
 * Cisco's vPC. Arista does not say anything of theirs over SNMP.
 *
 * @internal
 */
final class Mlags
{
    public static function find(Client $client, Discoverer $discoverer, Device $device): ?Mlag
    {
        if (!$discoverer->isFrom(Discoverer::CISCO)) {
            return null;
        }

        $mib = $client->mibs()->ciscoVpcMib();
        // there is only ever one, and a domain of zero is that there is none
        $peer = null;
        foreach ($mib->cVpcPeerKeepAliveTable()->valid('status') as $row) {
            if ($row->domainID !== 0) {
                $peer = $row;
                break;
            }
        }
        if ($peer === null) {
            return null;
        }

        $checks = $peer->status === CVpcPeerKeepAliveStatus::aliveButDomainIdDismatch ? [false] : [];
        $interfaces = [];
        foreach ($mib->cVpcStatusHostLinkTable()->valid('status') as $row) {
            $interfaces[$row->vpcID] = new MlagInterface(
                $row->vpcID,
                $row->ifIndex > 0 ? $device->linked($row->ifIndex) : null,
                $row->status === null ? null : $row->status === CVpcStatusHostLinkStatus::up,
                match ($row->status) {
                    // ours is down, and so it is using the other's
                    CVpcStatusHostLinkStatus::downStar => true,
                    CVpcStatusHostLinkStatus::down => false,
                    default => null,
                },
            );
            $checks[] = match ($row->consistencyStatus) {
                CVpcStatusHostLinkConsistencyStatus::success => true,
                CVpcStatusHostLinkConsistencyStatus::failed => false,
                default => null,
            };
        }
        ksort($interfaces);

        $ifIndex = null;
        foreach ($mib->cVpcStatusPeerLinkTable()->valid('ifIndex') as $row) {
            $ifIndex ??= $row->ifIndex;
        }
        $peerLink = $ifIndex === null ? null : $device->linked($ifIndex);

        return new Mlag(
            (string) $peer->domainID,
            match ($peer->status) {
                CVpcPeerKeepAliveStatus::alive, CVpcPeerKeepAliveStatus::aliveButDomainIdDismatch => true,
                // it is not being checked, or not while it is being upgraded
                CVpcPeerKeepAliveStatus::disabled, CVpcPeerKeepAliveStatus::suspendedAsISSU, null => null,
                default => false,
            },
            null,
            $peerLink,
            $peerLink?->operStatus === null ? null : $peerLink->isUp(),
            in_array(false, $checks, true) ? false : (in_array(true, $checks, true) ? true : null),
            $interfaces,
        );
    }
}
