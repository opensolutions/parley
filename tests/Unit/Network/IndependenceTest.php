<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit\Network;

use OpenSolutions\Snmp\Exception\NoSuchInterfaceException;
use OpenSolutions\Snmp\Mib\IanaMauMib\IANAifJackType;
use OpenSolutions\Snmp\Mib\IanaMauMib\IANAifMauMediaAvailable;
use OpenSolutions\Snmp\Mib\IfMib\IfAdminStatus;
use OpenSolutions\Snmp\Mib\IfMib\IfOperStatus;
use OpenSolutions\Snmp\Mib\MauMib\IfMauStatus;
use OpenSolutions\Snmp\Network\AdminStatus;
use OpenSolutions\Snmp\Network\Device;
use OpenSolutions\Snmp\Network\Jack;
use OpenSolutions\Snmp\Network\MediaAvailability;
use OpenSolutions\Snmp\Network\MediaStatus;
use OpenSolutions\Snmp\Network\OperStatus;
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
            preg_match_all('/OpenSolutions\\\\Snmp\\\\(?!Network\b)[\w\\\\]+/', file_get_contents($file), $m);
            self::assertSame([], array_diff($m[0], [NoSuchInterfaceException::class]), basename($file));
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
    public function testHasEveryValueThatSnmpHas(string $ours, string $mib): void
    {
        self::assertEqualsCanonicalizing(array_column($mib::cases(), 'name'), array_column($ours::cases(), 'value'));
    }
}
