<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Network\ArpEntry;
use OpenSolutions\Parley\Network\IpAddress;
use OpenSolutions\Parley\Snmp\Mib\IpMib\IpAddrEntry;
use OpenSolutions\Parley\Snmp\Mib\IpMib\IpAddressEntry;
use OpenSolutions\Parley\Snmp\Mib\IpMib\IpNetToMediaEntry;
use OpenSolutions\Parley\Snmp\Mib\IpMib\IpNetToPhysicalEntry;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

final class IpAddressesTest extends TestCase
{
    private const string MAC = "\x02\0\0\0\0\x01";
    private const string IPV6 = '2.16.32.1.13.184.0.0.0.0.0.0.0.0.0.0.0.1'; // 2001:db8::1

    public function testAddresses(): void
    {
        $prefix = fn (string $index) => new Value(ValueType::ObjectIdentifier, "1.3.6.1.2.1.4.32.1.5.$index");
        $ip = fn (string $address) => new Value(ValueType::IpAddress, $address);
        $device = Values::open(Values::device(
            Values::OTHER,
            [1 => 'et1', 2 => 'et2'],
            Values::table(IpAddressEntry::class, [
                '1.4.192.0.2.1' => ['ifIndex' => 1, 'type' => 1, 'prefix' => $prefix('1.1.4.192.0.2.0.24')],
                '1.4.192.0.2.255' => ['ifIndex' => 1, 'type' => 3, 'prefix' => $prefix('1.1.4.192.0.2.0.24')],
                self::IPV6 => ['ifIndex' => 1, 'type' => 1, 'prefix' => $prefix('1.2.16.32.1.13.184.0.0.0.0.0.0.0.0.0.0.0.0.64')],
                '4.20.254.128.0.0.0.0.0.0.0.0.0.0.0.0.0.5.0.0.0.2' => ['ifIndex' => 2, 'type' => 1, 'prefix' => new Value(ValueType::ObjectIdentifier, '0.0')],
            ]),
            // the older table, which has one of the same and another
            Values::table(IpAddrEntry::class, [
                '192.0.2.1' => ['addr' => $ip('192.0.2.1'), 'ifIndex' => 1, 'netMask' => $ip('255.255.255.0')],
                '127.0.0.1' => ['addr' => $ip('127.0.0.1'), 'ifIndex' => 1, 'netMask' => $ip('0.0.0.0')],
                '198.51.100.1' => ['addr' => $ip('198.51.100.1'), 'ifIndex' => 2, 'netMask' => $ip('255.255.255.252')],
            ]),
        ));

        self::assertSame(['192.0.2.1/24', '2001:db8::1/64', '127.0.0.1'], array_map(strval(...), $device->interface('et1')->ipAddresses));
        self::assertEquals([new IpAddress('fe80::5'), new IpAddress('198.51.100.1', 30)], $device->interface('et2')->ipAddresses);
        self::assertSame('["fe80::5","198.51.100.1\\/30"]', json_encode($device->interface('et2')->ipAddresses));
        self::assertTrue($device->interface('et2')->ipAddresses[0]->isIpv6());
        self::assertFalse($device->interface('et2')->ipAddresses[1]->isIpv6());
    }

    public function testArp(): void
    {
        $device = Values::open(Values::device(
            Values::OTHER,
            [1 => 'et1'],
            Values::table(IpNetToPhysicalEntry::class, [
                '1.' . self::IPV6 => ['physAddress' => self::MAC, 'type' => 3],
                '1.1.4.192.0.2.1' => ['physAddress' => self::MAC, 'type' => 4],
                '1.1.4.192.0.2.2' => ['physAddress' => self::MAC, 'type' => 5], // its own
                '1.1.4.192.0.2.3' => ['physAddress' => '', 'type' => 3], // no answer
                '1.1.4.192.0.2.4' => ['physAddress' => self::MAC, 'type' => 2],
                '1.1.192.0.2.6' => ['physAddress' => self::MAC, 'type' => 3], // without the length
                '1.7' => ['physAddress' => self::MAC, 'type' => 3], // nothing that we can use
            ]),
            Values::table(IpNetToMediaEntry::class, [
                '1.192.0.2.1' => ['physAddress' => self::MAC, 'type' => 4],
                '1.192.0.2.5' => ['physAddress' => self::MAC, 'type' => 3],
            ]),
        ));
        $et1 = $device->interface('et1');

        self::assertEquals([
            new ArpEntry('2001:db8::1', '02:00:00:00:00:01', $et1),
            new ArpEntry('192.0.2.1', '02:00:00:00:00:01', $et1, true),
            new ArpEntry('192.0.2.6', '02:00:00:00:00:01', $et1),
            new ArpEntry('192.0.2.5', '02:00:00:00:00:01', $et1),
        ], $device->arpTable);
    }
}
