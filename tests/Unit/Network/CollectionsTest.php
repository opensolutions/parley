<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Network;

use Parley\Network\ArpEntry;
use Parley\Network\ArpTableCollection;
use Parley\Network\Bgp;
use Parley\Network\BgpPrefixes;
use Parley\Network\BgpSession;
use Parley\Network\BgpSessionCollection;
use Parley\Network\BgpState;
use Parley\Network\Device;
use Parley\Network\MacTableCollection;
use Parley\Network\MacTableEntry;
use Parley\Network\Problem;
use Parley\Network\ProblemCollection;
use Parley\Network\ProblemKind;
use Parley\Network\Severity;
use Parley\Snmp\Client;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Those other than of interfaces, which have their own test
 */
final class CollectionsTest extends TestCase
{
    private const string MAC = '00:1b:2c:3d:4e:5f';

    #[TestWith(['00:1b:2c:3d:4e:5f'])]
    #[TestWith(['00-1B-2C-3D-4E-5F'])]
    #[TestWith(['001b.2c3d.4e5f'])]
    #[TestWith(['001B2C-3D4E5F'])]
    #[TestWith(['001b2c3d4e5f'])]
    #[TestWith([" 001b2c3d4e5f\n"])]
    #[TestWith(['0:1b:2c:3d:4e:5f'])]
    public function testMacAddressesCanBeInAnyFormat(string $macAddress): void
    {
        $macs = new MacTableCollection([
            new MacTableEntry('00:1b:2c:3d:4e:50', 10, null),
            new MacTableEntry(self::MAC, 10, null),
            new MacTableEntry(self::MAC, 20, null),
        ]);
        $arp = new ArpTableCollection([new ArpEntry('192.0.2.1', self::MAC, null), new ArpEntry('192.0.2.2', '00:1b:2c:3d:4e:50', null)]);

        self::assertSame([10, 20], $macs->forMac($macAddress)->pluck('vlan'));
        self::assertSame(['192.0.2.1'], $arp->forMac($macAddress)->pluck('ipAddress'));
    }

    #[TestWith([''])]
    #[TestWith(['001b2c3d4e'])]
    #[TestWith(['00:1b:2c:3d:4e:5g'])]
    #[TestWith(['1:b:2:3:4'])]
    #[TestWith(['192.0.2.1'])]
    public function testInvalidMacAddress(string $macAddress): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new MacTableCollection([])->forMac($macAddress);
    }

    public function testMacTable(): void
    {
        $macs = new MacTableCollection([
            new MacTableEntry('00:1b:2c:3d:4e:01', 10, null),
            new MacTableEntry('00:1b:2c:3d:4e:02', 20, null, true),
            new MacTableEntry('00:1b:2c:3d:4e:03', null, null),
            new MacTableEntry('00:1b:2c:3d:4e:04', 30, null),
        ]);

        self::assertSame([20, 30], $macs->onVlan(20, 30)->pluck('vlan'));
        self::assertSame(20, $macs->onVlan(20)[0]?->vlan, 'The keys start again from 0');
        self::assertCount(0, $macs->onVlan(0));
        self::assertSame([10, null, 30], $macs->dynamic()->pluck('vlan'));
        self::assertSame([30], $macs->dynamic()->onVlan(20, 30)->pluck('vlan'));
    }

    #[TestWith(['arista-7280cr3a'])]
    #[TestWith(['cisco'])]
    #[TestWith(['extreme'])]
    #[TestWith(['juniper-ex4600'])]
    public function testOnInterface(string $name): void
    {
        $device = self::device($name);
        [$macs, $arp] = [$device->macTable, $device->arpTable];
        $checked = 0;

        foreach ($device->interfaces as $if) {
            $found = $macs->onInterface($if);
            foreach ($found as $entry) {
                self::assertSame($if->lag ?? $if, $entry->interface);
                $checked += $entry->interface === $if ? 1 : 0;
            }
            self::assertSame($if->macTable->all(), $found->all());
            self::assertSame(array_values(array_filter($arp->all(), fn ($entry) => $entry->interface === $if)), $arp->onInterface($if)->all());
        }

        self::assertGreaterThan(0, $checked);
        self::assertCount($checked, $macs->filter(fn ($entry) => $entry->interface !== null));
    }

    public function testArpTable(): void
    {
        $arp = new ArpTableCollection([
            new ArpEntry('192.0.2.1', self::MAC, null, true),
            new ArpEntry('192.0.2.11', self::MAC, null),
            new ArpEntry('2001:db8::a', self::MAC, null),
        ]);

        self::assertSame(['192.0.2.1'], $arp->forIp('192.0.2.1')->pluck('ipAddress'));
        self::assertSame(['2001:db8::a'], $arp->forIp('2001:0DB8:0:0::000A')->pluck('ipAddress'));
        self::assertNull($arp->forIp('192.0.2.2')->first());
        self::assertSame(['192.0.2.11', '2001:db8::a'], $arp->dynamic()->pluck('ipAddress'));

        $this->expectException(\InvalidArgumentException::class);
        $arp->forIp('192.0.2');
    }

    public function testBgpSessions(): void
    {
        $sessions = new Bgp(64500, null, [
            '192.0.2.1' => self::session('192.0.2.1', 64501, BgpState::Established),
            '192.0.2.2' => self::session('192.0.2.2', 64502, BgpState::Active),
            '192.0.2.3' => self::session('192.0.2.3', 64503, BgpState::Idle, false),
            '192.0.2.4' => self::session('192.0.2.4', 64503, null),
            '192.0.2.5' => self::session('192.0.2.5', null, BgpState::Connect, null),
            '2001:db8::1' => self::session('2001:db8::1', 64501, BgpState::Established),
            '2001:db8::2' => self::session('2001:db8::2', 64502, BgpState::OpenSent),
        ])->sessions;
        $keys = fn (BgpSessionCollection $some): array => array_keys($some->all());

        self::assertSame(['192.0.2.1', '2001:db8::1'], $keys($sessions->established()));
        self::assertSame(['192.0.2.2', '192.0.2.5', '2001:db8::2'], $keys($sessions->down()));
        self::assertSame(['2001:db8::2'], $keys($sessions->ipv6()->down()));
        self::assertSame(['2001:db8::1', '2001:db8::2'], $keys($sessions->ipv6()));
        self::assertCount(5, $sessions->ipv4());
        self::assertSame(['192.0.2.1', '2001:db8::1'], $keys($sessions->withAs(64501)));
        self::assertCount(4, $sessions->withAs(64501, 64502));
        self::assertSame(64501, $sessions['192.0.2.1']?->as);
        self::assertNull($sessions['192.0.2.9'] ?? null);
    }

    public function testBgpCanBeUsedInJson(): void
    {
        $bgp = new Bgp(64500, null, ['192.0.2.1' => self::session('192.0.2.1', 64501, BgpState::Established)]);

        $json = json_decode(json_encode($bgp, JSON_THROW_ON_ERROR), true);
        self::assertSame([64500, 64501], [$json['as'], $json['sessions']['192.0.2.1']['as']]);
    }

    public function testProblems(): void
    {
        $device = self::device('cisco');
        [$one, $two] = [$device->interface('Gi0/1'), $device->interface('Gi0/2')];
        $problems = new ProblemCollection([
            new Problem(ProblemKind::Lag, Severity::Warning, 'a', $one),
            new Problem(ProblemKind::Bgp, Severity::Critical, 'b'),
            new Problem(ProblemKind::ErrorDisabled, Severity::Critical, 'c', $two),
            new Problem(ProblemKind::Duplex, Severity::Warning, 'd', $one),
        ]);

        self::assertSame(['b', 'c'], $problems->critical()->pluck('description'));
        self::assertSame('b', (string) $problems->critical()[0]);
        self::assertSame(['a', 'd'], $problems->onInterface($one)->pluck('description'));
        self::assertSame(['a', 'b'], $problems->ofKind(ProblemKind::Bgp, ProblemKind::Lag)->pluck('description'));
        self::assertTrue($problems->onInterface($one)->critical()->isEmpty());
    }

    public function testPrefixLimits(): void
    {
        self::assertNull(new BgpPrefixes(50, 50, 50)->percentOfLimit);
        self::assertSame(50.0, new BgpPrefixes(50, 10, null, 100)->percentOfLimit, 'Those received, before any filters');
        self::assertSame(10.0, new BgpPrefixes(null, 10, null, 100)->percentOfLimit);

        $problems = function (BgpPrefixes $prefixes): array {
            $session = new BgpSession('192.0.2.1', 64501, null, null, null, null, BgpState::Established, true, null, ['ipv4 unicast' => $prefixes], null, null, null);
            $source = new FakeSource([], bgp: new Bgp(64500, null, ['192.0.2.1' => $session]));

            return new Device($source)->problems()->map(fn (Problem $problem) => [$problem->severity, $problem->description]);
        };
        self::assertSame([], $problems(new BgpPrefixes(79, null, null, 100)));
        self::assertSame(
            [[Severity::Warning, 'BGP session with 192.0.2.1 (AS64501): 80% of its limit of 100 ipv4 unicast prefixes']],
            $problems(new BgpPrefixes(80, null, null, 100)),
        );
        self::assertSame([], $problems(new BgpPrefixes(80, null, null, 100, 90)), 'The device warns later than we do');
        self::assertCount(1, $problems(new BgpPrefixes(50, null, null, 100, 50)));
        self::assertSame(Severity::Critical, $problems(new BgpPrefixes(100, null, null, 100))[0][0]);
    }

    private static function session(string $address, ?int $as, ?BgpState $state, ?bool $isEnabled = true): BgpSession
    {
        return new BgpSession($address, $as, null, null, null, null, $state, $isEnabled, null, [], null, null, null);
    }

    private static function device(string $name): Device
    {
        return Client::replay(__DIR__ . "/../../fixtures/devices/$name.txt")->device();
    }
}
