<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Bgp;
use Parley\Network\BgpPrefixes;
use Parley\Network\BgpSession;
use Parley\Network\BgpState;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\Bgp4Mib;

/**
 * BGP4-MIB, the standard, does not have IPv6. Its replacement was never finished, but Arista and Juniper each have a draft of it.
 * Others have their own.
 *
 * @internal
 */
final class BgpSessions
{
    private const array AFI = [1 => 'ipv4', 2 => 'ipv6', 25 => 'l2vpn'];
    private const array SAFI = [1 => 'unicast', 2 => 'multicast', 4 => 'labeled-unicast', 65 => 'vpls', 70 => 'evpn', 128 => 'vpn', 133 => 'flowspec'];

    /** RFC 4271, with the subcodes from it, RFC 4486 and RFC 9384 */
    private const array ERRORS = [
        '1' => 'Message Header Error',
        '2' => 'OPEN Message Error',
        '2.2' => 'Bad Peer AS',
        '2.3' => 'Bad BGP Identifier',
        '2.6' => 'Unacceptable Hold Time',
        '2.7' => 'Unsupported Capability',
        '3' => 'UPDATE Message Error',
        '4' => 'Hold Timer Expired',
        '5' => 'Finite State Machine Error',
        '6' => 'Cease',
        '6.1' => 'Maximum Number of Prefixes Reached',
        '6.2' => 'Administrative Shutdown',
        '6.3' => 'Peer De-configured',
        '6.4' => 'Administrative Reset',
        '6.5' => 'Connection Rejected',
        '6.6' => 'Other Configuration Change',
        '6.7' => 'Connection Collision Resolution',
        '6.8' => 'Out of Resources',
        '6.9' => 'Hard Reset',
        '6.10' => 'BFD Down',
    ];

    public static function find(Client $client, Discoverer $discoverer): ?Bgp
    {
        $mib = new Bgp4Mib($client->fetch(Bgp4Mib::OBJECTS));
        $as = $mib->bgpLocalAs();

        $sessions = match (true) {
            $discoverer->isFrom(Discoverer::ARISTA) => self::arista($client),
            $discoverer->isFrom(Discoverer::JUNIPER) => self::juniper($client),
            $discoverer->isFrom(Discoverer::CISCO) => self::cisco($client),
            $discoverer->isFrom(Discoverer::HUAWEI) => self::huawei($client),
            $discoverer->isFrom(Discoverer::NOKIA) => self::nokia($client, $as),
            default => [],
        } ?: self::standard($client, $as);

        // this is zero if BGP is not configured, and 23456 if the real one does not fit
        $as = in_array($as, [null, 0, 23456], true)
            ? array_find(array_map(fn (BgpSession $s) => $s->localAs, $sessions), fn (?int $local) => $local !== null)
            : $as;
        if ($sessions === [] && $as === null) {
            return null;
        }

        return new Bgp($as, self::routerId($mib->bgpIdentifier()), $sessions);
    }

    /** @return array<string, BgpSession> */
    private static function standard(Client $client, ?int $as): array
    {
        $sessions = [];
        foreach ($client->mibs()->bgp4Mib()->bgpPeerTable()->valid('state') as $row) {
            $sessions[$row->remoteAddr] = new BgpSession(
                $row->remoteAddr,
                $row->remoteAs,
                self::routerId($row->identifier),
                self::localAddress($row->localAddr),
                $as === 0 ? null : $as,
                null,
                BgpState::tryFrom($row->state->name ?? ''),
                self::isEnabled($row->adminStatus?->name),
                $row->fsmEstablishedTime,
                [],
                $row->inUpdates,
                $row->outUpdates,
                self::error($row->lastError),
            );
        }

        return $sessions;
    }

    /** @return array<string, BgpSession> */
    private static function arista(Client $client): array
    {
        $prefixes = [];
        foreach ($client->mibs()->aristaBgp4v2Mib()->aristaBgp4V2PrefixGaugesTable()->valid() as $row) {
            $peer = "$row->aristaBgp4V2PeerInstance " . Address::ip($row->aristaBgp4V2PeerRemoteAddr);
            $prefixes[$peer][self::family($row->gaugesAfi, $row->gaugesSafi)] = new BgpPrefixes(
                $row->inPrefixes,
                $row->inPrefixesAccepted,
                $row->outPrefixes,
                $limit = self::limit($row->maxRoutes),
                // theirs is a number of prefixes rather than a percentage
                $limit > 0 && $row->maxRoutesWarnThreshold > 0 ? (int) round(100 * $row->maxRoutesWarnThreshold / $limit) : null,
            );
        }

        $sessions = [];
        foreach ($client->mibs()->aristaBgp4v2Mib()->aristaBgp4V2PeerTable()->valid('state') as $row) {
            $address = Address::ip($row->remoteAddr);
            if ($address === null) {
                continue;
            }

            // of these, whichever was last
            $received = [$row->lastErrorReceivedTime->ticks ?? 0, $row->lastErrorCodeReceived, $row->lastErrorSubCodeReceived];
            $sent = [$row->lastErrorSentTime->ticks ?? 0, $row->lastErrorCodeSent, $row->lastErrorSubCodeSent];
            [, $code, $subcode] = $sent[0] > $received[0] ? $sent : $received;

            $instance = $row->instance === 1 ? null : (string) $row->instance;
            $sessions[self::key($address, $instance)] = new BgpSession(
                $address,
                $row->remoteAs,
                self::routerId($row->remoteIdentifier),
                self::localAddress(Address::ip($row->localAddr)),
                $row->localAs,
                Hardware::text($row->description),
                BgpState::tryFrom($row->state->name ?? ''),
                self::isEnabled($row->adminStatus?->name),
                $row->fsmEstablishedTime,
                self::used($prefixes["$row->instance $address"] ?? [], $address),
                $row->inUpdates,
                $row->outUpdates,
                $code === null ? null : self::error(chr($code & 0xFF) . chr(($subcode ?? 0) & 0xFF)),
                $instance,
            );
        }

        return $sessions;
    }

    /** @return array<string, BgpSession> */
    private static function juniper(Client $client): array
    {
        $prefixes = [];
        foreach ($client->mibs()->bgp4V2MibJuniper()->jnxBgpM2PrefixCountersTable()->valid() as $row) {
            $prefixes[$row->jnxBgpM2PeerIndex][self::family($row->countersAfi, $row->countersSafi)] = new BgpPrefixes(
                $row->inPrefixes,
                $row->inPrefixesAccepted,
                $row->outPrefixes,
            );
        }

        $sessions = [];
        foreach ($client->mibs()->bgp4V2MibJuniper()->jnxBgpM2PeerTable()->valid('state') as $row) {
            $address = Address::ip($row->remoteAddr);
            if ($address === null) {
                continue;
            }

            $sent = ($row->lastErrorSentTime->ticks ?? 0) > ($row->lastErrorReceivedTime->ticks ?? 0);
            $instance = $row->routingInstance === 0 ? null : (string) $row->routingInstance;
            $sessions[self::key($address, $instance)] = new BgpSession(
                $address,
                $row->remoteAs,
                self::routerId($row->identifier),
                self::localAddress(Address::ip($row->localAddr)),
                $row->localAs,
                null,
                BgpState::tryFrom($row->state->name ?? ''),
                self::isEnabled($row->status?->name),
                $row->fsmEstablishedTime,
                $prefixes[$row->index ?? -1] ?? [],
                $row->inUpdates,
                $row->outUpdates,
                self::error($sent ? $row->lastErrorSent : $row->lastErrorReceived),
                $instance,
            );
        }

        return $sessions;
    }

    /** @return array<string, BgpSession> */
    private static function cisco(Client $client): array
    {
        $prefixes = [];
        foreach ($client->mibs()->ciscoBgp4Mib()->cbgpPeer2AddrFamilyPrefixTable()->valid() as $row) {
            $prefixes[Address::ip($row->cbgpPeer2RemoteAddr) ?? ''][self::family($row->cbgpPeer2AddrFamilyAfi, $row->cbgpPeer2AddrFamilySafi)]
                = new BgpPrefixes(null, $row->acceptedPrefixes, $row->advertisedPrefixes, self::limit($row->prefixAdminLimit), $row->prefixThreshold ?: null);
        }

        $sessions = [];
        foreach ($client->mibs()->ciscoBgp4Mib()->cbgpPeer2Table()->valid('state') as $row) {
            $address = Address::ip($row->remoteAddr);
            if ($address === null) {
                continue;
            }

            $sessions[$address] = new BgpSession(
                $address,
                $row->remoteAs,
                self::routerId($row->remoteIdentifier),
                self::localAddress(Address::ip($row->localAddr)),
                $row->localAs,
                null,
                BgpState::tryFrom($row->state->name ?? ''),
                self::isEnabled($row->adminStatus?->name),
                $row->fsmEstablishedTime,
                $prefixes[$address] ?? [],
                $row->inUpdates,
                $row->outUpdates,
                self::error($row->lastError),
            );
        }

        return $sessions;
    }

    /**
     * There is a row for each address family of a session
     *
     * @return array<string, BgpSession>
     */
    private static function huawei(Client $client): array
    {
        $mib = $client->mibs()->huaweiBgpVpnMib();

        $statistics = $more = [];
        foreach ($mib->hwBgpPeerStatisticTable()->valid() as $row) {
            $statistics["$row->peerVrfInstanceId " . Address::ip($row->peerAddr)] = $row;
        }
        foreach ($mib->hwBgpPeerSessionExtTable()->valid() as $row) {
            $more["$row->vrfId " . Address::ip($row->remoteAddr)] = $row;
        }

        $prefixes = $peers = [];
        foreach ($mib->hwBgpPeerAddrFamilyTable()->valid('state') as $row) {
            $address = Address::ip($row->ipAddr);
            if ($address !== null) {
                $peers["$row->instanceId $address"] ??= [$address, $row];
                $prefixes["$row->instanceId $address"][self::family($row->addrFamilyAfi, $row->addrFamilySafi)]
                    = new BgpPrefixes(
                        $row->prefixRcvCounter,
                        null,
                        $row->prefixAdvCounter,
                        self::limit($row->configRouteLimitNum),
                        $row->configRouteLimitThreshold ?: null,
                    );
            }
        }

        $sessions = [];
        foreach ($peers as $peer => [$address, $row]) {
            $counters = $statistics[$peer] ?? null;
            $extra = $more[$peer] ?? null;
            $instance = $row->instanceId === 0 ? null : Hardware::text($row->vrfName) ?? (string) $row->instanceId;

            $sessions[self::key($address, $instance)] = new BgpSession(
                $address,
                $row->remoteAs,
                self::routerId($row->remoteAddr),
                self::localAddress(Address::ip($extra?->localAddr)),
                null,
                Hardware::text($extra?->description),
                BgpState::tryFrom($row->state->name ?? ''),
                self::isEnabled($row->adminStatus?->name),
                $row->fsmEstablishedTime,
                $prefixes[$peer],
                $counters?->peerInUpdateMsgs,
                $counters?->peerOutUpdateMsgs,
                self::error($row->lastError),
                $instance,
            );
        }

        return $sessions;
    }

    /**
     * @param int|null $as This device's
     * @return array<string, BgpSession>
     */
    private static function nokia(Client $client, ?int $as): array
    {
        // for IPv4, this has some that theirs does not
        $standard = self::standard($client, $as);

        $sessions = [];
        foreach ($client->mibs()->timetraBgpMib()->tBgpPeerNgTable()->valid('ngConnState') as $row) {
            $address = Address::ip($row->ngAddress);
            if ($address === null) {
                continue;
            }

            $more = $row->ngInstanceIndex === 1 ? $standard[$address] ?? null : null;
            $prefixes = array_filter([
                'ipv4 unicast' => new BgpPrefixes($row->ngOperReceivedPrefixes, null, $row->ngOperSentPrefixes),
                'ipv6 unicast' => new BgpPrefixes($row->ngOperV6ReceivedPrefixes, null, $row->ngOperV6SentPrefixes),
                'ipv4 vpn' => new BgpPrefixes($row->ngOperVpnRecvPrefixes, null, $row->ngOperVpnSentPrefixes),
            ], fn (BgpPrefixes $of) => $of->received > 0 || $of->advertised > 0); // it has zero for those which are not in use

            // zero is that it is in the config of the group instead
            $instance = $row->ngInstanceIndex === 1 ? null : (string) $row->ngInstanceIndex;
            $sessions[self::key($address, $instance)] = new BgpSession(
                $address,
                $row->ngPeerAS4Byte ?: $row->ngPeerAS ?: $more?->as,
                $more?->routerId,
                self::localAddress(Address::ip($row->ngLocalAddress)) ?? $more?->localAddress,
                $row->ngLocalAS4Byte ?: ($as ?: null),
                Hardware::text($row->ngDescription),
                BgpState::tryFrom($row->ngConnState->name ?? '') ?? $more?->state,
                $row->ngShutdown === null ? $more?->isEnabled : !$row->ngShutdown,
                $more?->stateFor,
                $prefixes,
                $more?->updatesReceived,
                $more?->updatesSent,
                $more?->lastError,
                $instance,
            );
        }

        return $sessions;
    }

    /**
     * Arista has every address family that there is for each session, with zero for those which it does not use. One which it does use can
     * also have zero, and so we keep that which is the same as the address.
     *
     * @param array<string, BgpPrefixes> $prefixes
     * @return array<string, BgpPrefixes>
     */
    private static function used(array $prefixes, string $address): array
    {
        $own = str_contains($address, ':') ? 'ipv6 unicast' : 'ipv4 unicast';

        return array_filter(
            $prefixes,
            fn (BgpPrefixes $of, string $family) => $family === $own || $of->received > 0 || $of->advertised > 0 || $of->limit !== null,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** Zero, or the biggest number that there can be, is that there is none */
    private static function limit(?int $limit): ?int
    {
        return in_array($limit, [0, 2 ** 31 - 1, 2 ** 32 - 1], true) ? null : $limit;
    }

    private static function key(string $address, ?string $instance): string
    {
        return $instance === null ? $address : "$address $instance";
    }

    private static function family(int $afi, int $safi): string
    {
        return (self::AFI[$afi] ?? "afi $afi") . ' ' . (self::SAFI[$safi] ?? "safi $safi");
    }

    /**
     * These are start and stop in the standard, and running and halted in the drafts of its replacement
     */
    private static function isEnabled(?string $status): ?bool
    {
        return match ($status) {
            'start', 'running' => true,
            'stop', 'halted' => false,
            default => null,
        };
    }

    /**
     * @param string|null $id An address, or its four bytes. All zeros until there is a session.
     */
    private static function routerId(?string $id): ?string
    {
        $id = strlen($id ?? '') === 4 ? Address::ip($id) : $id;

        return in_array($id, ['', '0.0.0.0'], true) ? null : $id;
    }

    private static function localAddress(?string $address): ?string
    {
        return in_array($address, ['0.0.0.0', '::'], true) ? null : $address;
    }

    /**
     * @param string|null $error A byte with the code and another with the subcode
     */
    private static function error(?string $error): ?string
    {
        if (strlen($error ?? '') !== 2 || $error[0] === "\0") {
            return null;
        }

        $code = ord($error[0]);
        $subcode = ord($error[1]);

        return self::ERRORS["$code.$subcode"] ?? (self::ERRORS[$code] ?? "Error $code") . ($subcode === 0 ? '' : " ($subcode)");
    }
}
