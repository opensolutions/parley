<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit\Device;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Device\MediaType;
use OpenSolutions\Snmp\Mib\IanaMauMib;
use OpenSolutions\Snmp\Mib\IanaMauMib\IANAifJackType;
use OpenSolutions\Snmp\Mib\IanaMauMib\IANAifMauMediaAvailable;
use OpenSolutions\Snmp\Mib\MauMib\IfJackEntry;
use OpenSolutions\Snmp\Mib\MauMib\IfMauAutoNegEntry;
use OpenSolutions\Snmp\Mib\MauMib\IfMauEntry;
use OpenSolutions\Snmp\Mib\MauMib\IfMauStatus;
use OpenSolutions\Snmp\Transport\ReplayTransport;
use OpenSolutions\Snmp\Value;
use OpenSolutions\Snmp\ValueType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MediaTest extends TestCase
{
    #[TestWith(['1.3.6.1.2.1.26.4.35', '10GBASE-LR'])]
    #[TestWith(['1.3.6.1.2.1.26.4.55', '10GBASE-LRM'])]
    #[TestWith(['1.3.6.1.2.1.26.4.30', '1000BASE-T FD'])]
    #[TestWith(['1.3.6.1.2.1.26.4.2', '10BASE5'])]
    #[TestWith(['1.3.6.1.2.1.26.4.77', '100GBASE-LR4'])]
    #[TestWith(['1.3.6.1.2.1.26.4.103', '2.5GBASE-T'])]
    #[TestWith(['1.3.6.1.2.1.26.4.1', 'AUI'])]
    #[TestWith(['35', '10GBASE-LR'], 'Huawei')]
    #[TestWith(['1.3.6.1.4.1.1916.3.1.1.16', '10GBASE-ZR'], 'Extreme')]
    #[TestWith(['1.3.6.1.4.1.30065.3.4.1.35', '100GBASE-CWDM4'], 'Arista')]
    #[TestWith(['1.3.6.1.4.1.99999.1', null])]
    #[TestWith(['1.3.6.1.2.1.26.4.99999', null])]
    #[TestWith(['1.3.6.1.2.1.26.4', null])]
    public function testNames(string $type, ?string $name): void
    {
        self::assertSame($name, MediaType::name($type));
    }

    public function testEveryStandardTypeHasAName(): void
    {
        $names = array_map(MediaType::name(...), array_slice(array_keys(IanaMauMib::IDENTITIES), 1));

        self::assertGreaterThanOrEqual(250, count($names));
        self::assertNotContains(null, $names);
        self::assertSame($names, array_unique($names));
    }

    public function testMedia(): void
    {
        $device = self::device();
        $media = $device->media(12);

        self::assertSame('10GBASE-LR', $media?->type);
        self::assertSame('1.3.6.1.2.1.26.4.35', $media->rawType);
        self::assertSame(IfMauStatus::operational, $media->status);
        self::assertSame(IANAifMauMediaAvailable::available, $media->available);
        self::assertSame(IANAifJackType::fiberLC, $media->jack);
        self::assertTrue($media->autoNegotiationSupported);
        self::assertFalse($media->autoNegotiationEnabled);
    }

    public function testEmptyAndUnknownTypes(): void
    {
        $empty = self::device()->media(1);
        self::assertNotNull($empty);
        self::assertNull($empty->type);
        self::assertNull($empty->rawType, '0.0 is nothing');
        self::assertNull($empty->jack);
        self::assertNull($empty->autoNegotiationEnabled);

        $unknown = self::device()->media(120);
        self::assertNull($unknown?->type);
        self::assertSame('1.3.6.1.4.1.99999.1', $unknown?->rawType);
    }

    public function testOneInterfaceOnlyRequestsThatInterface(): void
    {
        $transport = self::transport();
        $device = new Client($transport);

        self::assertNull($device->media(2), 'Not 12 or 120');
        self::assertSame('10GBASE-LR', $device->media(12)?->type);
        self::assertStringEndsWith('.12', $transport->queries[count($transport->queries) - 1]);
    }

    public function testAllInterfaces(): void
    {
        $transport = self::transport();
        $types = array_map(fn ($media) => $media->type, new Client($transport)->allMedia());

        self::assertSame([1 => null, 12 => '10GBASE-LR', 120 => null], $types);
        self::assertCount(2, $transport->queries, 'Only what is used, for all interfaces at once');
    }

    private static function device(): Client
    {
        return new Client(self::transport());
    }

    private static function transport(): ReplayTransport
    {
        $integer = fn (int $value) => new Value(ValueType::Integer, $value);
        $values = [];

        foreach ([1 => '0.0', 12 => '1.3.6.1.2.1.26.4.35', 120 => '1.3.6.1.4.1.99999.1'] as $ifIndex => $type) {
            $values[IfMauEntry::COLUMNS['ifIndex'] . ".$ifIndex.1"] = $integer($ifIndex);
            $values[IfMauEntry::COLUMNS['type'] . ".$ifIndex.1"] = new Value(ValueType::ObjectIdentifier, $type);
        }

        return new ReplayTransport($values + [
            IfMauEntry::COLUMNS['status'] . '.12.1' => $integer(3),
            IfMauEntry::COLUMNS['mediaAvailable'] . '.12.1' => $integer(3),
            IfMauEntry::COLUMNS['autoNegSupported'] . '.12.1' => $integer(1),
            IfJackEntry::COLUMNS['type'] . '.12.1.1' => $integer(IANAifJackType::fiberLC->value),
            IfMauAutoNegEntry::COLUMNS['adminStatus'] . '.12.1' => $integer(2),
        ]);
    }
}
