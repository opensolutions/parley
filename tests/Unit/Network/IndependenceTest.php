<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Network;

use OpenSolutions\Parley\Exception\NoSuchInterfaceException;
use OpenSolutions\Parley\Network\AdminStatus;
use OpenSolutions\Parley\Network\BgpState;
use OpenSolutions\Parley\Network\Capability;
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\Jack;
use OpenSolutions\Parley\Network\MediaAvailability;
use OpenSolutions\Parley\Network\MediaStatus;
use OpenSolutions\Parley\Network\OperStatus;
use OpenSolutions\Parley\Network\StpRole;
use OpenSolutions\Parley\Network\StpState;
use OpenSolutions\Parley\Snmp\Mib\AristaBgp4v2Mib\AristaBgp4V2PeerState;
use OpenSolutions\Parley\Snmp\Mib\Bgp4Mib\BgpPeerState;
use OpenSolutions\Parley\Snmp\Mib\Bgp4V2MibJuniper\JnxBgpM2PeerState;
use OpenSolutions\Parley\Snmp\Mib\BridgeMib\Dot1dStpPortState;
use OpenSolutions\Parley\Snmp\Mib\CiscoBgp4Mib\CbgpPeer2State;
use OpenSolutions\Parley\Snmp\Mib\CiscoStpExtensionsMib\StpxRSTPPortRoleValue;
use OpenSolutions\Parley\Snmp\Mib\HuaweiBgpVpnMib\HwBgpPeerState;
use OpenSolutions\Parley\Snmp\Mib\IanaMauMib\IANAifJackType;
use OpenSolutions\Parley\Snmp\Mib\IanaMauMib\IANAifMauMediaAvailable;
use OpenSolutions\Parley\Snmp\Mib\IfMib\IfAdminStatus;
use OpenSolutions\Parley\Snmp\Mib\IfMib\IfOperStatus;
use OpenSolutions\Parley\Snmp\Mib\LldpMib\LldpSystemCapabilitiesMap;
use OpenSolutions\Parley\Snmp\Mib\MauMib\IfMauStatus;
use OpenSolutions\Parley\Snmp\Mib\TimetraBgpMib\TBgpPeerNgConnState;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The model does not depend on SNMP, so that it can be used with other protocols
 */
final class IndependenceTest extends TestCase
{
    public function testOnlyUsesItself(): void
    {
        $files = glob(__DIR__ . '/../../../src/Network/*.php');
        self::assertGreaterThan(10, count($files));

        foreach ($files as $file) {
            preg_match_all('/OpenSolutions\\\\Parley\\\\(?!(?:Network|Exception)\b)[\w\\\\]+/', file_get_contents($file), $m);
            self::assertSame([], $m[0], basename($file));
        }
    }

    public function testProtocolsDoNotUseEachOther(): void
    {
        $source = __DIR__ . '/../../../src';
        foreach (['Eapi' => 'Snmp', 'Snmp' => 'Eapi'] as $one => $other) {
            foreach ([...glob("$source/$one/*.php"), ...glob("$source/$one/*/*.php")] as $file) {
                self::assertStringNotContainsString("OpenSolutions\\Parley\\$other\\", file_get_contents($file), basename($file));
            }
        }
    }

    public function testWithAnotherProtocol(): void
    {
        $device = new Device(new FakeSource(['et1' => 1, 'et2' => 2, 'ae1' => 3, 'ae1.10' => 4], [4 => 3], [3 => [1, 2]]));

        self::assertSame('switch1', $device->name);
        self::assertSame('Example Networks', $device->platform->vendor);
        self::assertSame(['et1', 'et2'], $device->interfaces->physical()->up()->pluck('name'));
        self::assertSame(['ae1'], $device->interfaces->lags()->pluck('name'));
        self::assertSame(['et1', 'et2'], $device->interface('ae1')->members->pluck('name'));
        self::assertSame($device->interface('ae1'), $device->interface('et2')->lag);
        self::assertSame($device->interface('ae1'), $device->interface(4)->parent);
        self::assertSame(['ae1.10'], $device->interface('ae1')->subinterfaces->pluck('name'));
        self::assertNull($device->findInterface('et9'));

        try {
            $device->interface(9);
            self::fail('Expected an exception');
        } catch (NoSuchInterfaceException) {
        }
    }

    /**
     * SNMP's values are matched by name, and so one that is missing or misspelt would be null
     *
     * @param class-string<\BackedEnum> $ours
     * @param class-string<\BackedEnum> $mib
     */
    #[TestWith([AdminStatus::class, IfAdminStatus::class])]
    #[TestWith([OperStatus::class, IfOperStatus::class])]
    #[TestWith([MediaStatus::class, IfMauStatus::class])]
    #[TestWith([MediaAvailability::class, IANAifMauMediaAvailable::class])]
    #[TestWith([Jack::class, IANAifJackType::class])]
    #[TestWith([Capability::class, LldpSystemCapabilitiesMap::class])]
    #[TestWith([StpState::class, Dot1dStpPortState::class])]
    #[TestWith([StpRole::class, StpxRSTPPortRoleValue::class])]
    #[TestWith([BgpState::class, BgpPeerState::class])]
    #[TestWith([BgpState::class, AristaBgp4V2PeerState::class])]
    #[TestWith([BgpState::class, JnxBgpM2PeerState::class])]
    #[TestWith([BgpState::class, CbgpPeer2State::class])]
    #[TestWith([BgpState::class, HwBgpPeerState::class])]
    #[TestWith([BgpState::class, TBgpPeerNgConnState::class])]
    public function testHasEveryValueThatSnmpHas(string $ours, string $mib): void
    {
        self::assertEqualsCanonicalizing(array_column($mib::cases(), 'name'), array_column($ours::cases(), 'value'));
    }
}
