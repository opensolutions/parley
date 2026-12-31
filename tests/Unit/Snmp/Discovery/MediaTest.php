<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\Jack;
use OpenSolutions\Parley\Network\MediaAvailability;
use OpenSolutions\Parley\Network\MediaStatus;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Discovery\MediaType;
use OpenSolutions\Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use OpenSolutions\Parley\Snmp\Mib\IanaMauMib;
use OpenSolutions\Parley\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Parley\Snmp\Mib\MauMib\IfJackEntry;
use OpenSolutions\Parley\Snmp\Mib\MauMib\IfMauAutoNegEntry;
use OpenSolutions\Parley\Snmp\Mib\MauMib\IfMauEntry;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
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

    #[TestWith(['SFP+-10G-LR @ 0/0/1', '10GBASE-LR'], 'Juniper')]
    #[TestWith(['QSFP+-40G-SR4 @ 0/0/24', '40GBASE-SR4'])]
    #[TestWith(['QSFP28-100G-AOC-1M @ 0/0/0', '100GBASE-AOC'])]
    #[TestWith(['SFP-LX10 @ 0/0/3', '1000BASE-LX10'])]
    #[TestWith(['SFP-T @ 0/0/2', '1000BASE-T'])]
    #[TestWith(['1000BaseLX SFP', '1000BASE-LX'], 'Cisco')]
    #[TestWith(['DWDM-5494 SFP', null])]
    #[TestWith(['PIC: 8XSFPP PIC @ 0/1/*', null])]
    #[TestWith(['', null])]
    public function testNamesFromDescriptions(string $description, ?string $name): void
    {
        self::assertSame($name, MediaType::fromDescription($description));
    }

    public function testMauMib(): void
    {
        $media = self::device()->interface(12)->media;

        self::assertSame('10GBASE-LR', $media?->type);
        self::assertSame('1.3.6.1.2.1.26.4.35', $media->rawType);
        self::assertSame(MediaStatus::Operational, $media->status);
        self::assertSame(MediaAvailability::Available, $media->available);
        self::assertSame(Jack::FiberLc, $media->jack);
        self::assertTrue($media->autoNegotiationSupported);
        self::assertFalse($media->autoNegotiationEnabled);
    }

    public function testEmptyAndUnknownTypes(): void
    {
        $empty = self::device()->interface(1)->media;
        self::assertNotNull($empty);
        self::assertNull($empty->type);
        self::assertNull($empty->rawType, '0.0 is nothing');
        self::assertNull($empty->jack);
        self::assertNull($empty->autoNegotiationEnabled);

        $unknown = self::device()->interface(120)->media;
        self::assertNull($unknown?->type);
        self::assertSame('1.3.6.1.4.1.99999.1', $unknown?->rawType);

        self::assertNull(self::device()->interface(2)->media, 'Not 12 or 120');
    }

    public function testHardware(): void
    {
        $string = fn (string $value) => new Value(ValueType::OctetString, $value);
        $values = [IfEntry::COLUMNS['descr'] . '.7' => $string('xe-0/0/1')];
        foreach ([5 => ['SFP+-10G-LR @ 0/0/1', '740-021309'], 6 => ['SFP+-10G-SR @ 0/0/2', '']] as $i => [$descr, $model]) {
            $values[EntPhysicalEntry::COLUMNS['descr'] . ".$i"] = $string($descr);
            $values[EntPhysicalEntry::COLUMNS['modelName'] . ".$i"] = $string($model);
        }
        $media = new Client(new ReplayTransport($values))->device()->interface(7)->media;

        self::assertSame('10GBASE-LR', $media?->type);
        self::assertSame('SFP+-10G-LR @ 0/0/1', $media->rawType);
        self::assertNull($media->status);
    }

    private static function device(): Device
    {
        return new Client(new ReplayTransport(self::values()))->device();
    }

    /** @return array<string, Value> */
    private static function values(): array
    {
        $integer = fn (int $value) => new Value(ValueType::Integer, $value);
        $values = [IfEntry::COLUMNS['index'] . '.2' => $integer(2)];

        foreach ([1 => '0.0', 12 => '1.3.6.1.2.1.26.4.35', 120 => '1.3.6.1.4.1.99999.1'] as $ifIndex => $type) {
            $values[IfEntry::COLUMNS['index'] . ".$ifIndex"] = $integer($ifIndex);
            $values[IfMauEntry::COLUMNS['ifIndex'] . ".$ifIndex.1"] = $integer($ifIndex);
            $values[IfMauEntry::COLUMNS['type'] . ".$ifIndex.1"] = new Value(ValueType::ObjectIdentifier, $type);
        }

        return $values + [
            IfMauEntry::COLUMNS['status'] . '.12.1' => $integer(3),
            IfMauEntry::COLUMNS['mediaAvailable'] . '.12.1' => $integer(3),
            IfMauEntry::COLUMNS['autoNegSupported'] . '.12.1' => $integer(1),
            IfJackEntry::COLUMNS['type'] . '.12.1.1' => $integer(14), // fiberLC
            IfMauAutoNegEntry::COLUMNS['adminStatus'] . '.12.1' => $integer(2),
        ];
    }
}
