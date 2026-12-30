<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit\Tools;

use OpenSolutions\Snmp\Tools\Anonymiser;
use OpenSolutions\Snmp\Transport\ReplayTransport;
use OpenSolutions\Snmp\Value;
use OpenSolutions\Snmp\ValueType;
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
        self::assertSame('SecretOS on device01 (device01), 192.0.2.1, 02:00:00:00:00:00, S/N X', $raw('1.3.6.1.2.1.1.1.0'));
        self::assertSame('1.3.6.1.4.1.30065.1.1', $raw('1.3.6.1.2.1.1.2.0'));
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
