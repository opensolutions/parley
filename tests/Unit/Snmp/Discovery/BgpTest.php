<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Snmp\Discovery;

use Parley\Network\Bgp;
use Parley\Network\BgpPrefixes;
use Parley\Network\BgpSession;
use Parley\Network\BgpState;
use Parley\Snmp\Mib\AristaBgp4v2Mib\AristaBgp4V2PeerEntry;
use Parley\Snmp\Mib\AristaBgp4v2Mib\AristaBgp4V2PrefixGaugesEntry;
use Parley\Snmp\Mib\Bgp4Mib;
use Parley\Snmp\Mib\Bgp4Mib\BgpPeerEntry;
use Parley\Snmp\Mib\Bgp4V2MibJuniper\JnxBgpM2PeerEntry;
use Parley\Snmp\Mib\Bgp4V2MibJuniper\JnxBgpM2PrefixCountersEntry;
use Parley\Snmp\Mib\CiscoBgp4Mib\CbgpPeer2AddrFamilyPrefixEntry;
use Parley\Snmp\Mib\CiscoBgp4Mib\CbgpPeer2Entry;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BgpTest extends TestCase
{
    private const string IPV6 = '2.16.32.1.13.184.0.0.0.0.0.0.0.0.0.0.0.2'; // 2001:db8::2

    public function testStandard(): void
    {
        $bgp = Values::open(Values::device(
            Values::OTHER,
            [],
            Values::objects(Bgp4Mib::OBJECTS, ['bgpLocalAs' => 64500, 'bgpIdentifier' => self::ip('192.0.2.1')]),
            Values::table(BgpPeerEntry::class, [
                '192.0.2.2' => [
                    'identifier' => self::ip('198.51.100.2'),
                    'state' => 6,
                    'adminStatus' => 2,
                    'localAddr' => self::ip('192.0.2.1'),
                    'remoteAs' => 64501,
                    'fsmEstablishedTime' => 3600,
                    'inUpdates' => 10,
                    'outUpdates' => 20,
                    'lastError' => "\0\0",
                ],
                '192.0.2.3' => [
                    'identifier' => self::ip('0.0.0.0'),
                    'state' => 1,
                    'adminStatus' => 1,
                    'localAddr' => self::ip('0.0.0.0'),
                    'remoteAs' => 64502,
                    'lastError' => "\x06\x02",
                ],
            ]),
        ))->bgp;

        self::assertEquals(new Bgp(64500, '192.0.2.1', [
            '192.0.2.2' => new BgpSession('192.0.2.2', 64501, '198.51.100.2', '192.0.2.1', 64500, null, BgpState::Established, true, 3600, [], 10, 20, null),
            '192.0.2.3' => new BgpSession('192.0.2.3', 64502, null, null, 64500, null, BgpState::Idle, false, null, [], null, null, 'Administrative Shutdown'),
        ]), $bgp);
        self::assertTrue($bgp->sessions['192.0.2.2']->isEstablished());
        self::assertFalse($bgp->sessions['192.0.2.3']->isEstablished());
        self::assertFalse($bgp->sessions['192.0.2.2']->isIpv6());
    }

    #[TestWith([null])]
    #[TestWith([0])]
    public function testNone(?int $as): void
    {
        $values = $as === null ? [] : Values::objects(Bgp4Mib::OBJECTS, ['bgpLocalAs' => $as]);
        self::assertNull(Values::open(Values::device(Values::OTHER, [], $values))->bgp);
    }

    public function testArista(): void
    {
        $peer = [
            'localAddr' => (string) inet_pton('2001:db8::1'),
            'localAs' => 4_200_000_000,
            'remoteAs' => 64501,
            'remoteIdentifier' => "\xC6\x33\x64\x02",
            'adminStatus' => 2,
            'state' => 6,
            'description' => 'a peer',
            'fsmEstablishedTime' => 60,
            'inUpdates' => 1,
            'outUpdates' => 2,
            'lastErrorCodeReceived' => 6,
            'lastErrorSubCodeReceived' => 4,
            'lastErrorReceivedTime' => self::ticks(100),
            'lastErrorCodeSent' => 4,
            'lastErrorSubCodeSent' => 0,
            'lastErrorSentTime' => self::ticks(200),
        ];
        $bgp = Values::open(Values::device(
            Values::ARISTA,
            [],
            Values::objects(Bgp4Mib::OBJECTS, ['bgpLocalAs' => 23456]),
            Values::table(AristaBgp4V2PeerEntry::class, ['1.' . self::IPV6 => $peer]),
            Values::table(AristaBgp4V2PrefixGaugesEntry::class, [
                '1.' . self::IPV6 . '.2.1' => ['inPrefixes' => 5, 'inPrefixesAccepted' => 4, 'outPrefixes' => 3, 'maxRoutes' => 200, 'maxRoutesWarnThreshold' => 150],
                // which it does not use
                '1.' . self::IPV6 . '.1.128' => ['inPrefixes' => 0, 'inPrefixesAccepted' => 0, 'outPrefixes' => 0, 'maxRoutes' => 0],
            ]),
        ))->bgp;

        self::assertSame(4_200_000_000, $bgp?->as, 'BGP4-MIB does not have room for this');
        self::assertEquals(['2001:db8::2' => new BgpSession(
            '2001:db8::2',
            64501,
            '198.51.100.2',
            '2001:db8::1',
            4_200_000_000,
            'a peer',
            BgpState::Established,
            true,
            60,
            ['ipv6 unicast' => new BgpPrefixes(5, 4, 3, 200, 75)],
            1,
            2,
            'Hold Timer Expired', // the most recent
        )], $bgp->sessions->all());
        self::assertTrue($bgp->sessions['2001:db8::2']->isIpv6());
    }

    /**
     * Junos leaves out the length of the addresses in the index. The second would otherwise look like it has one.
     */
    #[TestWith(['0.1.192.0.2.1.1.192.0.2.2', '192.0.2.2'])]
    #[TestWith(['0.1.4.0.2.1.1.4.0.2.2', '4.0.2.2'])]
    #[TestWith(['0.2.32.1.13.184.0.0.0.0.0.0.0.0.0.0.0.1.2.32.1.13.184.0.0.0.0.0.0.0.0.0.0.0.2', '2001:db8::2'])]
    #[TestWith(['0.1.4.192.0.2.1.1.4.192.0.2.2', '192.0.2.2'], 'with the length, as in the standard')]
    public function testJunos(string $index, string $address): void
    {
        $sessions = Values::open(Values::device(
            Values::JUNIPER,
            [],
            Values::table(JnxBgpM2PeerEntry::class, [$index => [
                'identifier' => "\xC6\x33\x64\x02",
                'state' => 3,
                'status' => 2,
                'localAddr' => "\xC0\0\x02\x01",
                'localAs' => 64500,
                'remoteAs' => 64501,
                'index' => 7,
                'lastErrorReceived' => "\x03\x05",
                'lastErrorReceivedTime' => self::ticks(5),
            ]]),
            Values::table(JnxBgpM2PrefixCountersEntry::class, ['7.1.1' => ['inPrefixes' => 9, 'inPrefixesAccepted' => 8, 'outPrefixes' => 7]]),
        ))->bgp?->sessions;

        self::assertSame([$address], array_keys($sessions?->all() ?? []));
        $session = $sessions[$address];
        self::assertSame([$address, 64501, '198.51.100.2', 64500], [$session->address, $session->as, $session->routerId, $session->localAs]);
        self::assertSame([BgpState::Active, true, null], [$session->state, $session->isEnabled, $session->stateFor]);
        self::assertEquals(['ipv4 unicast' => new BgpPrefixes(9, 8, 7)], $session->prefixes);
        self::assertSame('UPDATE Message Error (5)', $session->lastError);
    }

    public function testCisco(): void
    {
        $sessions = Values::open(Values::device(
            Values::CISCO,
            [],
            Values::table(CbgpPeer2Entry::class, [self::IPV6 => ['state' => 6, 'adminStatus' => 2, 'remoteAs' => 64501, 'localAs' => 64500, 'remoteIdentifier' => self::ip('198.51.100.2')]]),
            Values::table(CbgpPeer2AddrFamilyPrefixEntry::class, [self::IPV6 . '.2.1' => ['acceptedPrefixes' => 4, 'advertisedPrefixes' => 3, 'prefixAdminLimit' => 100, 'prefixThreshold' => 80]]),
        ))->bgp?->sessions;

        self::assertSame(['2001:db8::2'], array_keys($sessions?->all() ?? []));
        self::assertEquals(['ipv6 unicast' => new BgpPrefixes(null, 4, 3, 100, 80)], $sessions['2001:db8::2']->prefixes);
        self::assertSame('198.51.100.2', $sessions['2001:db8::2']->routerId);
    }

    private static function ip(string $address): Value
    {
        return new Value(ValueType::IpAddress, $address);
    }

    private static function ticks(int $ticks): Value
    {
        return new Value(ValueType::TimeTicks, $ticks);
    }
}
