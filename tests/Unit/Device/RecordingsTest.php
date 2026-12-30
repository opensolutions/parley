<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit\Device;

use OpenSolutions\Snmp\Client;
use PHPUnit\Framework\TestCase;

/**
 * Real devices, recorded by tools/record.php
 */
final class RecordingsTest extends TestCase
{
    /**
     * The recording does not have IEEE8023-LAG-MIB, and so the LAGs are from the interface stack
     */
    public function testArista7280(): void
    {
        $device = Client::replay(__DIR__ . '/../../fixtures/devices/arista-7280.txt');

        self::assertStringStartsWith('Arista Networks EOS version 4.18.0F', (string) $device->system()->description);
        self::assertSame([
            'Port-Channel1' => ['Ethernet6', 'Ethernet7'],
            'Port-Channel2' => ['Ethernet50/1'],
            'Port-Channel3' => ['Ethernet52/1'],
            'Port-Channel5' => ['Ethernet18', 'Ethernet20'],
            'Port-Channel1000' => ['Ethernet47', 'Ethernet48'],
            'Port-Channel1100' => [],
        ], self::lags($device));

        $types = array_count_values(array_map(fn ($media) => $media->type ?? 'none', $device->allMedia()));
        ksort($types);
        self::assertSame([
            '1000BASE-T FD' => 19,
            '100GBASE-AR4' => 8, // one of Arista's own types
            '100GBASE-LR4' => 12,
            '10GBASE-LR' => 13,
            'none' => 20,
        ], $types);
    }

    /**
     * @return array<string, list<string>>
     */
    private static function lags(Client $device): array
    {
        $lags = [];
        foreach ($device->lags() as $lag) {
            $lags[$lag->interface->name] = array_values(array_map(fn ($if) => $if->name, $lag->members));
        }

        return $lags;
    }
}
