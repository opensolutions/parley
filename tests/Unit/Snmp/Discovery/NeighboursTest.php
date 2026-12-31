<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Network\Capability;
use OpenSolutions\Parley\Network\Neighbour;
use OpenSolutions\Parley\Network\NeighbourProtocol;
use OpenSolutions\Parley\Snmp\Mib\BridgeMib\Dot1dBasePortEntry;
use OpenSolutions\Parley\Snmp\Mib\CiscoCdpMib\CdpCacheEntry;
use OpenSolutions\Parley\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Parley\Snmp\Mib\LldpMib\LldpLocPortEntry;
use OpenSolutions\Parley\Snmp\Mib\LldpMib\LldpRemEntry;
use OpenSolutions\Parley\Snmp\Mib\LldpMib\LldpRemManAddrEntry;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class NeighboursTest extends TestCase
{
    private const array REMOTE = ['chassisIdSubtype' => 4, 'chassisId' => "\x02\0\0\0\0\x09", 'portIdSubtype' => 5, 'portId' => 'Ethernet1', 'sysName' => 'sw2.example.com'];

    public function testLldp(): void
    {
        $device = Values::open(Values::device(
            Values::OTHER,
            [1 => 'et1', 2 => 'et2'],
            Values::table(LldpLocPortEntry::class, [7 => ['idSubtype' => 5, 'id' => 'et2']]),
            Values::table(LldpRemEntry::class, ['0.7.1' => self::REMOTE + [
                'portDesc' => 'to sw1',
                'sysDesc' => 'An OS',
                'sysCapSupported' => "\x28",
                'sysCapEnabled' => "\x20",
            ]]),
            Values::table(LldpRemManAddrEntry::class, [
                '0.7.1.1.4.192.0.2.2' => ['addrIfSubtype' => 2],
                '0.7.1.2.16.32.1.13.184.0.0.0.0.0.0.0.0.0.0.0.2' => ['addrIfSubtype' => 2],
                '0.7.1.6.6.2.0.0.0.0.9' => ['addrIfSubtype' => 2],
            ]),
        ));

        self::assertEquals([new Neighbour(
            NeighbourProtocol::Lldp,
            'sw2.example.com',
            'Ethernet1',
            'to sw1',
            'An OS',
            null,
            '02:00:00:00:00:09',
            ['192.0.2.2', '2001:db8::2'],
            [Capability::Bridge],
            null,
            'Ethernet1',
        )], $device->interface('et2')->neighbours);
        self::assertTrue($device->interface('et2')->neighbours[0]->is(Capability::Bridge));
        self::assertFalse($device->interface('et2')->neighbours[0]->is(Capability::Router));
        self::assertSame([], $device->interface('et1')->neighbours);
    }

    /**
     * There is nothing standard to say which interface a port is
     *
     * @param array<string, int|string> $local
     */
    #[TestWith([['idSubtype' => 5, 'id' => 'et2']], 'its name')]
    #[TestWith([['idSubtype' => 7, 'id' => '502']], 'its ifIndex, with Junos')]
    #[TestWith([['idSubtype' => 3, 'id' => "\x02\0\0\0\0\x02"]], 'its MAC address')]
    #[TestWith([['idSubtype' => 3, 'id' => "\x02\0\0\0\0\x01", 'desc' => 'et2']], 'its description, as two have that address')]
    #[TestWith([['idSubtype' => 7, 'id' => 'something else']], 'its number is that of BRIDGE-MIB')]
    #[TestWith([[], 502], 'its number is the ifIndex')]
    public function testFindsTheInterface(array $local, int $number = 7): void
    {
        $device = Values::open(Values::device(
            Values::OTHER,
            [500 => 'et0', 501 => 'et1', 502 => 'et2'],
            Values::table(IfEntry::class, [
                500 => ['physAddress' => "\x02\0\0\0\0\x01"],
                501 => ['physAddress' => "\x02\0\0\0\0\x01"],
                502 => ['physAddress' => "\x02\0\0\0\0\x02"],
            ]),
            Values::table(Dot1dBasePortEntry::class, [7 => ['portIfIndex' => 502]]),
            Values::table(LldpLocPortEntry::class, [$number => $local]),
            Values::table(LldpRemEntry::class, ["0.$number.1" => self::REMOTE]),
        ));

        self::assertSame([502], array_keys(array_filter($device->interfaces->map(fn ($if) => $if->neighbours))));
    }

    /**
     * @param array<string, int|string> $remote
     */
    #[TestWith([['portIdSubtype' => 5, 'portId' => 'Ethernet1', 'portDesc' => 'to sw1'], 'Ethernet1'], 'a name')]
    #[TestWith([['portIdSubtype' => 7, 'portId' => '513', 'portDesc' => 'xe-0/0/1'], 'xe-0/0/1'], 'Junos')]
    #[TestWith([['portIdSubtype' => 7, 'portId' => 'Unit 0/21', 'portDesc' => 'to sw1'], 'Unit 0/21'], 'a name of its own')]
    #[TestWith([['portIdSubtype' => 3, 'portId' => "\x02\0\0\0\0\x05", 'portDesc' => 'eth0'], 'eth0'], 'a server')]
    #[TestWith([['portIdSubtype' => 3, 'portId' => "\x02\0\0\0\0\x05", 'portDesc' => ''], '02:00:00:00:00:05'], 'just an address')]
    #[TestWith([['portIdSubtype' => 4, 'portId' => "\x01\xC0\0\x02\x05"], '192.0.2.5'], 'an IP address')]
    public function testTheirPort(array $remote, string $expected): void
    {
        $device = Values::open(Values::device(Values::OTHER, [1 => 'et1'], Values::table(LldpRemEntry::class, ['0.1.1' => $remote + self::REMOTE])));

        self::assertSame($expected, $device->interface(1)->neighbours[0]->port);
    }

    public function testCdp(): void
    {
        $cdp = [
            'address' => "\xC0\0\x02\x03",
            'version' => 'Cisco NX-OS',
            'deviceId' => 'SW3.example.com(ABC123)',
            'devicePort' => 'Ethernet1/3',
            'platform' => 'N9K',
            'capabilities' => "\0\0\x02\x29",
            'nativeVLAN' => 10,
        ];
        $device = Values::open(Values::device(
            Values::CISCO,
            [1 => 'Gi0/1', 2 => 'Gi0/2', 3 => 'Gi0/3'],
            Values::table(CdpCacheEntry::class, ['1.4' => $cdp, '2.5' => $cdp, '3.6' => ['deviceId' => 'phone', 'devicePort' => 'Port 1']]), // the last does not say its address
            Values::table(LldpRemEntry::class, ['0.2.1' => ['sysName' => 'sw3'] + self::REMOTE, '0.2.2' => self::REMOTE]),
        ));

        self::assertEquals([new Neighbour(
            NeighbourProtocol::Cdp,
            'SW3.example.com',
            'Ethernet1/3',
            null,
            'Cisco NX-OS',
            'N9K',
            null,
            ['192.0.2.3'],
            [Capability::Router, Capability::Bridge],
            10,
        )], $device->interface('Gi0/1')->neighbours);

        self::assertSame('phone', $device->interface('Gi0/3')->neighbours[0]->name);

        // the same device by both is just one neighbour, with what each has
        $both = $device->interface('Gi0/2')->neighbours;
        self::assertSame(['sw3', 'sw2.example.com'], array_column($both, 'name'));
        self::assertSame([NeighbourProtocol::Lldp, 'Ethernet1', 'N9K', 10, ['192.0.2.3']], [
            $both[0]->protocol, $both[0]->port, $both[0]->platform, $both[0]->nativeVlan, $both[0]->addresses,
        ]);
        self::assertNull($both[1]->platform);
    }
}
