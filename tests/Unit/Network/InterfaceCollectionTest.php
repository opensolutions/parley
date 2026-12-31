<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Network;

use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\InterfaceCollection;
use OpenSolutions\Parley\Network\InterfaceKind;
use OpenSolutions\Parley\Network\NetworkInterface;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class InterfaceCollectionTest extends TestCase
{
    #[TestWith(['arista-7280'])]
    #[TestWith(['cisco'])]
    #[TestWith(['extreme'])]
    #[TestWith(['juniper-ex4600'])]
    public function testFiltersAgreeWithTheInterfaces(string $name): void
    {
        $device = self::device($name);
        $expect = function (\Closure $check, InterfaceCollection $actual) use ($device): void {
            $expected = [];
            foreach ($device->interfaces as $ifIndex => $if) {
                if ($check($if)) {
                    $expected[$ifIndex] = $if;
                }
            }
            self::assertSame($expected, $actual->all());
        };

        $expect(fn ($if) => $if->kind === InterfaceKind::Physical, $device->interfaces->physical());
        $expect(fn ($if) => $if->kind === InterfaceKind::Subinterface, $device->interfaces->subinterfaces());
        $expect(fn ($if) => $if->kind === InterfaceKind::Vlan, $device->interfaces->vlans());
        $expect(fn ($if) => $if->operStatus?->value === 'up', $device->interfaces->up());
        $expect(fn ($if) => $if->adminStatus?->value === 'up', $device->interfaces->enabled());
        $expect(
            fn ($if) => in_array($if->kind, [InterfaceKind::Vlan, InterfaceKind::Other], true),
            $device->interfaces->ofKind(InterfaceKind::Vlan, InterfaceKind::Other),
        );

        $lags = $device->lags->all();
        ksort($lags);
        self::assertNotSame([], $lags);
        $expect(fn ($if) => isset($lags[$if->ifIndex]), $device->interfaces->lags());
        $expect(fn ($if) => isset($lags[$if->ifIndex]), $device->interfaces->ofKind(InterfaceKind::Lag));
    }

    public function testFiltersCanBeChained(): void
    {
        $lags = self::device('extreme')->interfaces->physical()->lags();

        self::assertSame(['1:8', '1:16', '1:37', '1:49'], $lags->pluck('name'));
        self::assertSame(['1:49'], $lags->filter(fn ($if) => $if->name === '1:49')->pluck('name'));
        self::assertTrue($lags->vlans()->isEmpty());
        self::assertFalse($lags->vlans()->isNotEmpty());
        self::assertTrue($lags->isNotEmpty());
        self::assertFalse($lags->isEmpty());
    }

    public function testFirst(): void
    {
        $device = Client::replay(__DIR__ . '/../../fixtures/router01.txt')->device();

        self::assertSame('lo', $device->interfaces->first()?->name);
        self::assertSame($device->interface(2), $device->interfaces->first(fn ($if) => $if->name === 'ge-0/0/1'));
        self::assertSame($device->interface(10), $device->interfaces->first(fn ($if, int $ifIndex) => $ifIndex > 2));
        self::assertNull($device->interfaces->first(fn () => false));
        self::assertNull($device->interfaces->filter(fn () => false)->first());
    }

    public function testAsAnArray(): void
    {
        $interfaces = Client::replay(__DIR__ . '/../../fixtures/router01.txt')->device()->interfaces;

        self::assertCount(3, $interfaces);
        self::assertSame([1, 2, 10], array_keys(iterator_to_array($interfaces)));
        self::assertSame($interfaces->all(), iterator_to_array($interfaces));
        self::assertSame([1 => 1, 2 => 2, 10 => 10], $interfaces->map(fn (NetworkInterface $if, int $ifIndex) => $ifIndex));
        self::assertTrue(isset($interfaces[10]));
        self::assertFalse(isset($interfaces[3]));
        self::assertSame('ge-0/0/1', $interfaces[2]?->name);
        self::assertNull($interfaces[3]);
    }

    public function testCannotBeChanged(): void
    {
        $interfaces = self::device('cisco')->interfaces;

        try {
            unset($interfaces[1]);
            self::fail('Expected an exception');
        } catch (\LogicException) {
        }

        $this->expectException(\LogicException::class);
        $interfaces[1] = $interfaces->first();
    }

    public function testOnlyRequestsWhatAFilterNeeds(): void
    {
        $transport = ReplayTransport::fromFile(__DIR__ . '/../../fixtures/devices/juniper-ex4600.txt');
        $interfaces = new Client($transport)->device()->interfaces;
        $before = count($transport->queries);

        $interfaces->up()->up();
        self::assertCount($before + 1, $transport->queries);
    }

    public function testKindsCanBeUsedInJson(): void
    {
        self::assertSame('["physical"]', json_encode([self::device('cisco')->interface('Gi0/1')->kind], JSON_THROW_ON_ERROR));
        self::assertSame(InterfaceKind::Lag, InterfaceKind::from('lag'));
    }

    private static function device(string $name): Device
    {
        return Client::replay(__DIR__ . "/../../fixtures/devices/$name.txt")->device();
    }
}
