<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Network;

use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\Link;
use OpenSolutions\Parley\Network\Neighbour;
use OpenSolutions\Parley\Network\NeighbourProtocol;
use OpenSolutions\Parley\Network\Topology;
use PHPUnit\Framework\TestCase;

final class TopologyTest extends TestCase
{
    /** @var list<string> */
    private array $connected = [];

    public function testDiscover(): void
    {
        $network = Topology::discover($this->network()['sw1'], $this->connect(...));

        self::assertSame(['sw1', 'sw2', 'sw3'], array_keys($network->devices));
        self::assertSame(['sw2', 'phone', 'sw3'], $this->connected, 'Each just once');
        self::assertSame([
            'sw1 et1 - sw2 et1',
            'sw1 et2 - sw2 et2',
            'sw1 et3 - phone', // which we could not ask
            'sw2 et3 - sw3 et1',
        ], array_map(fn (Link $link) => "{$link->from->device->name} {$link->from->name} - "
            . ($link->to === null ? $link->neighbour->name : "{$link->to->device->name} {$link->to->name}"), $network->links));
    }

    public function testLimit(): void
    {
        self::assertSame(['sw1', 'sw2'], array_keys(Topology::discover($this->network()['sw1'], $this->connect(...), 2)->devices));
        self::assertSame(['sw2'], $this->connected);
    }

    private function connect(Neighbour $neighbour): ?Device
    {
        $name = Neighbour::key($neighbour->name);
        $this->connected[] = $name;

        return $this->network()[$name] ?? null;
    }

    /** @return array<string, Device> A ring of sw1 and sw2 with two links, and sw3 beyond them */
    private function network(): array
    {
        $to = fn (string $name, string $port) => [new Neighbour(NeighbourProtocol::Lldp, $name, $port)];
        $device = fn (string $name, array $neighbours) => new Device(new FakeSource(['et1' => 1, 'et2' => 2, 'et3' => 3], neighbours: $neighbours, name: $name));

        return [
            'sw1' => $device('sw1', [1 => $to('SW2.example.com', 'et1'), 2 => $to('sw2', 'et2'), 3 => $to('phone', 'p1')]),
            'sw2' => $device('sw2', [1 => $to('sw1', 'et1'), 2 => $to('sw1', 'et2'), 3 => [new Neighbour(NeighbourProtocol::Lldp, 'sw3', 'to sw2', portId: '1')]]), // as Junos does
            'sw3' => $device('sw3', [1 => $to('sw2', 'et3')]),
        ];
    }
}
