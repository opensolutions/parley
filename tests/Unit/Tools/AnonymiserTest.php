<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Tools;

use Parley\Snmp\Transport\ReplayTransport;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use Parley\Tools\Anonymiser;
use PHPUnit\Framework\TestCase;

final class AnonymiserTest extends TestCase
{
    private const string MAC = "\x00\x1C\x73\xAA\xBB\xCC";

    public function testNothingIdentifiableIsLeft(): void
    {
        $string = fn (string $value) => new Value(ValueType::OctetString, $value);
        $values = new Anonymiser()->anonymise([
            '1.3.6.1.2.1.1.1.0' => $string('SecretOS on secret-sw1 (secret-sw1.secret.net), 10.1.2.3, 00:1c:73:aa:bb:cc, S/N SECRET123'),
            '1.3.6.1.2.1.1.2.0' => new Value(ValueType::ObjectIdentifier, '1.3.6.1.4.1.30065.1.1'),
            '1.3.6.1.2.1.1.4.0' => $string('secret person'),
            '1.3.6.1.2.1.1.5.0' => $string('secret-sw1.secret.net'),
            '1.3.6.1.2.1.1.6.0' => $string('secret place'),
            '1.3.6.1.2.1.1.9.1.3.1' => $string('secret and not known to be safe'),
            '1.3.6.1.2.1.2.2.1.2.1' => $string('Ethernet1'),
            '1.3.6.1.2.1.2.2.1.6.1' => $string(self::MAC),
            '1.3.6.1.2.1.2.2.1.6.2' => $string(self::MAC),
            '1.3.6.1.2.1.2.2.1.6.3' => $string("\0\0\0\0\0\0"),
            '1.3.6.1.2.1.2.2.1.6.4' => $string(''),
            '1.3.6.1.2.1.31.1.1.1.6.1' => new Value(ValueType::Counter64, 123456789),
            '1.3.6.1.2.1.31.1.1.1.18.1' => $string('secret customer'),
            '1.3.6.1.2.1.31.1.1.1.18.2' => $string(''),
            '1.3.6.1.2.1.4.20.1.1.10.1.2.3' => new Value(ValueType::IpAddress, '10.1.2.3'),
            '1.3.6.1.6.3.10.2.1.1.0' => $string("\x80\x00\x75\x71\x03" . self::MAC),
            '1.2.840.10006.300.43.1.2.1.1.3.1' => $string(self::MAC),
            '1.2.840.10006.300.43.1.2.1.1.13.1' => new Value(ValueType::Integer, 100),
            '1.2.840.10006.300.43.1.2.1.1.21.1' => $string("\xBC"),
            '1.3.6.1.4.1.2636.3.18.1.5.0' => $string('secret person'),
            // the name of a queue is in these: secret, and best-effort
            '1.3.6.1.4.1.2636.3.15.2.1.2.6.115.101.99.114.101.116' => new Value(ValueType::Integer, 1),
            '1.3.6.1.4.1.2636.3.15.2.1.2.11.98.101.115.116.45.101.102.102.111.114.116' => new Value(ValueType::Integer, 0),
            '1.3.6.1.4.1.30065.3.15.1.1.1.5.1' => new Value(ValueType::Counter64, 123456789),
            '1.3.6.1.4.1.1916.1.4.1.1' => new Value(ValueType::Integer, 1),
            '1.3.6.1.4.1.1916.1.4.14.1.1.1' => new Value(ValueType::Counter64, 123456789),
        ]);

        $text = Anonymiser::format($values);
        self::assertStringNotContainsStringIgnoringCase('secret-', $text);
        self::assertStringNotContainsStringIgnoringCase('secret ', $text);
        self::assertStringNotContainsString('SECRET123', $text);
        self::assertStringNotContainsString('10.1.2.3', $text);
        self::assertStringNotContainsStringIgnoringCase('AA BB CC', $text);
        self::assertStringNotContainsStringIgnoringCase('aa:bb:cc', $text);
        self::assertStringNotContainsString('123456789', $text);

        $raw = fn (string $oid) => $values[$oid]->raw ?? null;
        self::assertNull($raw('1.3.6.1.4.1.1916.1.4.1.1'), 'Numbers are only kept from where we know that they are safe');
        self::assertNull($raw('1.3.6.1.4.1.2636.3.15.2.1.2.6.115.101.99.114.101.116'));
        self::assertSame(0, $raw('1.3.6.1.4.1.2636.3.15.2.1.2.11.98.101.115.116.45.101.102.102.111.114.116'));
        self::assertSame('SecretOS on device01 (device01), 192.0.2.1, 02:00:00:00:00:00, S/N X', $raw('1.3.6.1.2.1.1.1.0'));
        self::assertSame('1.3.6.1.4.1.30065.1.1', $raw('1.3.6.1.2.1.1.2.0'));
        self::assertSame(0, $raw('1.3.6.1.4.1.1916.1.4.14.1.1.1'), 'Counters are kept, but not their values');
        self::assertSame('Ethernet1', $raw('1.3.6.1.2.1.2.2.1.2.1'));
        self::assertSame('Description of 1', $raw('1.3.6.1.2.1.31.1.1.1.18.1'));
        self::assertSame('', $raw('1.3.6.1.2.1.31.1.1.1.18.2'), 'Still empty');
        self::assertSame(100, $raw('1.2.840.10006.300.43.1.2.1.1.13.1'));
        self::assertSame("\xBC", $raw('1.2.840.10006.300.43.1.2.1.1.21.1'));

        // the same address is still the same everywhere, and none is still none
        self::assertSame("\x02\x00\x00\x00\x00\x01", $raw('1.3.6.1.2.1.2.2.1.6.1'));
        self::assertSame($raw('1.3.6.1.2.1.2.2.1.6.1'), $raw('1.3.6.1.2.1.2.2.1.6.2'));
        self::assertSame($raw('1.3.6.1.2.1.2.2.1.6.1'), $raw('1.2.840.10006.300.43.1.2.1.1.3.1'));
        self::assertSame("\0\0\0\0\0\0", $raw('1.3.6.1.2.1.2.2.1.6.3'));
        self::assertSame('', $raw('1.3.6.1.2.1.2.2.1.6.4'));
    }

    public function testNamesOfVlansAreReplacedButNotThoseOfPorts(): void
    {
        $descr = '1.3.6.1.2.1.2.2.1.2';
        $name = '1.3.6.1.2.1.31.1.1.1.1';
        $string = fn (string $value) => new Value(ValueType::OctetString, $value);

        $kept = [
            "$descr.1" => 'X670G2-48x-4q Port 1',
            "$name.1" => '1:1',
            "$name.2" => 'GigabitEthernet1/0/48',
            "$name.3" => 'xe-0/0/1.100',
            "$name.4" => 'Port-Channel5',
            "$name.5" => 'VirtualRouter0',
            "$name.6" => 'Vlan100',
            "$name.7" => 'Default',
        ];
        $anonymiser = new Anonymiser();
        $values = array_map(fn (Value $value) => $value->raw, $anonymiser->anonymise([
            '1.3.6.1.2.1.1.1.0' => $string('ExtremeXOS (X670G2-48x-4q) version 22.5.1.7 22.5.1.7 by x from 10.1.2.3'),
            ...array_map($string, $kept),
            "$descr.20" => $string('VLAN 00012 (vl_customer2)'),
            "$name.20" => $string('vl_customer2'),
            "$name.21" => $string('Vlan-Customer'),
            "$name.22" => $string("Port\xFC"),
            "$name.23" => $string('Mgmt rtif(10.1.2.3/24)'),
        ]));

        self::assertSame('ExtremeXOS (X670G2-48x-4q) version 22.5.1.7 22.5.1.7 by x from 192.0.2.1', $values['1.3.6.1.2.1.1.1.0']);
        self::assertSame($kept, array_intersect_key($values, $kept));
        self::assertSame('VLAN 00012 (name1)', $values["$descr.20"]);
        self::assertSame('name1', $values["$name.20"], 'The same name everywhere');
        self::assertSame('name2', $values["$name.21"]);
        self::assertSame('name3', $values["$name.22"]);
        self::assertSame('Mgmt rtif(192.0.2.1/24)', $values["$name.23"]);
        self::assertSame(['vl_customer2', 'Vlan-Customer', "Port\xFC"], $anonymiser->replaced);
    }

    public function testTransceiversAreKeptWithOtherSerialNumbers(): void
    {
        $string = fn (string $value) => new Value(ValueType::OctetString, $value);
        $kept = [
            '1.3.6.1.2.1.47.1.1.1.1.2.100' => 'Xcvr for Ethernet8',
            '1.3.6.1.2.1.47.1.1.1.1.13.100' => 'P.1396.10',
            '1.3.6.1.4.1.2636.3.60.1.1.1.1.1.500' => "\0\x01\0", // Junos optics are found using their alarms
            '1.3.6.1.4.1.2636.3.60.1.2.1.1.2.500.0' => "\x40",
        ];
        $values = new Anonymiser()->anonymise(array_map($string, $kept + [
            '1.3.6.1.2.1.47.1.1.1.1.11.100' => 'SECRET1 ',
            '1.3.6.1.2.1.47.1.1.1.1.11.101' => 'SECRET2',
            '1.3.6.1.2.1.47.1.1.1.1.11.102' => 'SECRET1',
            '1.3.6.1.2.1.47.1.1.1.1.11.103' => 'BUILTIN',
            '1.3.6.1.2.1.47.1.1.1.1.14.100' => 'an alias',
            '1.3.6.1.2.1.47.1.1.1.1.15.100' => 'an asset tag',
            '1.3.6.1.4.1.2636.3.1.3.0' => 'SERIAL2',
            '1.3.6.1.4.1.2636.3.1.8.1.7.2.1.1.0' => 'SERIAL3',
        ]));

        self::assertEquals($kept + [
            '1.3.6.1.2.1.47.1.1.1.1.11.100' => 'SERIAL1',
            '1.3.6.1.2.1.47.1.1.1.1.11.101' => 'SERIAL2',
            '1.3.6.1.2.1.47.1.1.1.1.11.102' => 'SERIAL1',
            '1.3.6.1.2.1.47.1.1.1.1.11.103' => 'BUILTIN',
        ], array_map(fn (Value $value) => $value->raw, $values));
    }

    public function testDisks(): void
    {
        $name = '1.3.6.1.2.1.25.2.3.1.3';
        $names = ['Flash', 'RAM', '/dev/ad1s1f: var file system, mounted on: /var', '/mnt/secret', 'secret'];
        $values = new Anonymiser()->anonymise(array_combine(
            ["$name.1", "$name.2", "$name.3", "$name.4", "$name.5"],
            array_map(fn (string $value) => new Value(ValueType::OctetString, $value), $names),
        ));

        self::assertSame(array_slice($names, 0, 3), array_values(array_map(fn (Value $value) => $value->raw, $values)));
    }

    public function testMikrotik(): void
    {
        $string = fn (string $value) => new Value(ValueType::OctetString, $value);
        $mib = '1.3.6.1.4.1.14988.1.1';
        $values = new Anonymiser()->anonymise([
            '1.3.6.1.2.1.31.1.1.1.1.2' => $string('sfp1-SecretCustomer'),
            "$mib.7.3.0" => $string('SECRET1'),
            "$mib.3.100.1.2.17" => $string('cpu-temperature'),
            "$mib.3.100.1.3.17" => new Value(ValueType::Integer, 41),
            "$mib.11.1.1.2.1" => new Value(ValueType::IpAddress, '10.1.2.3'),
            "$mib.11.1.1.3.1" => $string("\x64\xD1\x54\x00\x00\x01"),
            "$mib.11.1.1.6.1" => $string('secret-router'),
            "$mib.11.1.1.7.1" => $string('SECRET-LICENCE'),
            "$mib.19.1.1.2.2" => $string('sfp1-SecretCustomer'),
            "$mib.19.1.1.12.2" => $string('SECRET2'),
            "$mib.4.1.0" => $string('SECRET-LICENCE'),
            '1.0.8802.1.1.2.1.4.1.1.5.0.5.1' => $string('64:D1:54:00:00:01'),
        ]);
        $raw = array_map(fn (Value $value) => $value->raw, $values);

        self::assertStringNotContainsStringIgnoringCase('secret', implode(' ', $raw));
        self::assertSame($raw['1.3.6.1.2.1.31.1.1.1.1.2'], $raw["$mib.19.1.1.2.2"], 'So that they still match');
        self::assertSame(['SERIAL1', 'SERIAL2'], [$raw["$mib.7.3.0"], $raw["$mib.19.1.1.12.2"]]);
        self::assertSame("\x02\0\0\0\0\x01", $raw["$mib.11.1.1.3.1"]);
        self::assertSame('02:00:00:00:00:01', $raw['1.0.8802.1.1.2.1.4.1.1.5.0.5.1'], 'The same one, as text');
        self::assertSame(['cpu-temperature', 41], [$raw["$mib.3.100.1.2.17"], $raw["$mib.3.100.1.3.17"]]);
        self::assertArrayNotHasKey("$mib.11.1.1.2.1", $raw);
    }

    public function testNeighboursAndVlans(): void
    {
        $string = fn (string $value) => new Value(ValueType::OctetString, $value);
        $lldp = '1.0.8802.1.1.2.1.4.1.1';
        $anonymiser = new Anonymiser();
        $values = array_map(fn (Value $value) => $value->raw, $anonymiser->anonymise([
            "$lldp.5.0.1.1" => $string(self::MAC),
            "$lldp.7.0.1.1" => $string('Ethernet1'),
            "$lldp.8.0.1.1" => $string('SecretCustomer port 1'),
            "$lldp.9.0.1.1" => $string('secret-sw.example.net'),
            "$lldp.10.0.1.1" => $string('Linux secret-sw 6.1'),
            "$lldp.12.0.1.1" => $string("\x28"),
            '1.0.8802.1.1.2.1.4.2.1.3.0.1.1.1.4.10.1.2.3' => new Value(ValueType::Integer, 2),
            '1.3.6.1.4.1.9.9.23.1.2.1.1.4.1.1' => $string("\x0A\x01\x02\x03"),
            '1.3.6.1.4.1.9.9.23.1.2.1.1.6.1.1' => $string('SECRET-SW(SERIAL1)'),
            '1.3.6.1.4.1.9.9.46.1.3.1.1.4.1.10' => $string('VLAN0010'),
            '1.3.6.1.4.1.9.9.46.1.3.1.1.4.1.20' => $string('SecretCustomer'),
            '1.3.6.1.2.1.17.1.1.0' => $string(self::MAC),
            '1.3.6.1.2.1.17.2.5.0' => $string("\x80\0" . self::MAC),
            '1.3.6.1.2.1.17.4.3.1.1.170.187.204.1.2.3' => $string("\xAA\xBB\xCC\x01\x02\x03"),
            '1.3.6.1.2.1.17.7.1.2.2.1.2.10.170.187.204.1.2.3' => new Value(ValueType::Integer, 5),
            '1.3.6.1.4.1.1916.1.16.4.1.3.170.187.204.1.2.3.1000005' => new Value(ValueType::Integer, 1001),
            '1.3.6.1.4.1.6527.3.1.2.4.2.4.1.5.7.170.187.204.1.2.3' => new Value(ValueType::Integer, 101),
            '1.3.6.1.4.1.6527.3.1.2.59.4.1.1.9.55.101.1.3' => $string('secret-sw'),
            '1.3.6.1.4.1.6527.3.1.2.2.4.2.1.7.1.101' => $string('secret customer'),
            '1.3.6.1.4.1.2011.5.25.42.2.1.3.1.4.170.187.204.1.2.3.10.1.48' => new Value(ValueType::Integer, 5),
            '1.3.6.1.4.1.2011.5.25.42.2.1.3.1.4.170.187.204.1.2.3.10.3.97.98.99' => new Value(ValueType::Integer, 5),
            '1.3.6.1.2.1.25.2.3.1.3.1' => $string('Physical memory'),
            '1.3.6.1.2.1.25.2.3.1.3.2' => $string('/home/secret'),
            '1.3.6.1.4.1.1916.1.1.1.27.1.4.1' => $string('SERIAL2'),
            '1.3.6.1.4.1.1916.1.32.2.2.1.2.1' => $string('1048576'),
            '1.3.6.1.2.1.4.35.1.4.1.1.4.10.1.2.3' => $string(self::MAC),
            '1.3.6.1.2.1.15.3.1.9.10.1.2.3' => new Value(ValueType::Integer, 64500),
        ]));

        $mac = "\x02\0\0\0\0\x01";
        self::assertSame([
            "$lldp.5.0.1.1" => $mac,
            "$lldp.7.0.1.1" => 'Ethernet1',
            "$lldp.8.0.1.1" => 'name1 port 1',
            "$lldp.9.0.1.1" => 'neighbour1',
            "$lldp.12.0.1.1" => "\x28",
            '1.3.6.1.4.1.9.9.23.1.2.1.1.6.1.1' => 'neighbour1',
            '1.3.6.1.4.1.9.9.46.1.3.1.1.4.1.10' => 'VLAN0010',
            '1.3.6.1.4.1.9.9.46.1.3.1.1.4.1.20' => 'name1',
            '1.3.6.1.2.1.17.1.1.0' => $mac,
            '1.3.6.1.2.1.17.2.5.0' => "\x80\0$mac",
            '1.3.6.1.2.1.17.4.3.1.1.2.0.0.0.0.2' => "\x02\0\0\0\0\x02",
            '1.3.6.1.2.1.17.7.1.2.2.1.2.10.2.0.0.0.0.2' => 5,
            '1.3.6.1.4.1.1916.1.16.4.1.3.2.0.0.0.0.2.1000005' => 1001,
            '1.3.6.1.4.1.6527.3.1.2.4.2.4.1.5.7.2.0.0.0.0.2' => 101,
            '1.3.6.1.4.1.6527.3.1.2.59.4.1.1.9.55.101.1.3' => 'neighbour1',
            '1.3.6.1.4.1.2011.5.25.42.2.1.3.1.4.2.0.0.0.0.2.10.1.48' => 5,
            '1.3.6.1.2.1.25.2.3.1.3.1' => 'Physical memory',
            '1.3.6.1.4.1.1916.1.32.2.2.1.2.1' => '1048576',
        ], $values, 'Nothing else is kept, including IP addresses and BGP sessions');
    }

    public function testTheFormatCanBeReplayed(): void
    {
        $values = [
            '1.1.1' => new Value(ValueType::OctetString, 'a "quoted" \\ name'),
            '1.1.2' => new Value(ValueType::OctetString, "\x00\xFF\n"),
            '1.1.3' => new Value(ValueType::OctetString, ''),
            '1.1.4' => new Value(ValueType::Integer, -1),
            '1.1.5' => new Value(ValueType::Unsigned, 4294967295),
            '1.1.6' => new Value(ValueType::Counter64, '18446744073709551615'),
            '1.1.7' => new Value(ValueType::TimeTicks, 123),
            '1.1.8' => new Value(ValueType::ObjectIdentifier, '1.3.6'),
            '1.1.9' => new Value(ValueType::IpAddress, '192.0.2.1'),
            '1.1.10' => new Value(ValueType::Float, 0.5),
        ];

        $file = tempnam(sys_get_temp_dir(), 'snmp');
        file_put_contents($file, Anonymiser::format($values));

        try {
            self::assertEquals($values, ReplayTransport::fromFile($file)->walk('1'));
        } finally {
            unlink($file);
        }
    }
}
