<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Network;

use Parley\Network\AdminStatus;
use Parley\Network\Bgp;
use Parley\Network\ConfigChange;
use Parley\Network\Counters;
use Parley\Network\Device;
use Parley\Network\DeviceSource;
use Parley\Network\Duplex;
use Parley\Network\ErrorDetail;
use Parley\Network\Health;
use Parley\Network\InterfaceKind;
use Parley\Network\Isis;
use Parley\Network\Lacp;
use Parley\Network\Media;
use Parley\Network\Mlag;
use Parley\Network\Neighbour;
use Parley\Network\NetworkInterface;
use Parley\Network\OperStatus;
use Parley\Network\Ospf;
use Parley\Network\Platform;
use Parley\Network\RouteCount;
use Parley\Network\SpanningTree;
use Parley\Network\Stack;
use Parley\Network\System;
use Parley\Network\Transceiver;
use Parley\Network\Vlan;

/**
 * A device which knows nothing of SNMP, as another protocol would provide
 */
final readonly class FakeSource implements DeviceSource
{
    /**
     * @param array<string, int> $names ifIndex by name
     * @param array<int, int> $parents
     * @param array<int, list<int>> $lags
     * @param array<int, list<Neighbour>> $neighbours
     */
    public function __construct(
        private array $names,
        private array $parents = [],
        private array $lags = [],
        private array $neighbours = [],
        private string $name = 'switch1',
        private ?Bgp $bgp = null,
    ) {
    }

    public function system(): System
    {
        return new System($this->name, 'A switch', 60, null, null);
    }

    public function platform(): Platform
    {
        return new Platform('Example Networks', 'EX-1');
    }

    public function interfaces(Device $device): array
    {
        $interfaces = [];
        foreach ($this->names as $ifIndex) {
            $interfaces[$ifIndex] = $this->interface($device, $ifIndex);
        }

        return $interfaces;
    }

    public function interface(Device $device, int $ifIndex): ?NetworkInterface
    {
        $name = array_search($ifIndex, $this->names, true);
        if ($name === false) {
            return null;
        }
        $kind = match (true) {
            isset($this->parents[$ifIndex]) => InterfaceKind::Subinterface,
            isset($this->lags[$ifIndex]) => InterfaceKind::Lag,
            default => InterfaceKind::Physical,
        };

        return new class ($device, $this, $ifIndex, $name, $kind) extends NetworkInterface {
            public function __construct(
                Device $device,
                DeviceSource $source,
                public int $ifIndex,
                public ?string $name,
                public InterfaceKind $kind,
                public ?int $type = null,
                public ?string $descr = null,
                public ?string $alias = null,
                public ?AdminStatus $adminStatus = AdminStatus::Up,
                public ?OperStatus $operStatus = OperStatus::Up,
                public ?\DateTimeImmutable $lastChange = null,
                public ?int $speed = 10000,
                public ?int $mtu = null,
                public ?string $macAddress = null,
                public int|string|null $inOctets = null,
                public int|string|null $outOctets = null,
                public int|string|null $inUnicastPackets = null,
                public int|string|null $outUnicastPackets = null,
                public int|string|null $inMulticastPackets = null,
                public int|string|null $outMulticastPackets = null,
                public int|string|null $inBroadcastPackets = null,
                public int|string|null $outBroadcastPackets = null,
                public ?int $inErrors = null,
                public ?int $outErrors = null,
                public ?int $inDiscards = null,
                public ?int $outDiscards = null,
                public Counters $counters = new Counters(0),
                public ?ErrorDetail $errorDetail = null,
                public array $queues = [],
                public ?Duplex $duplex = null,
                public ?int $statusChanges = null,
                public ?string $errorDisabledReason = null,
                public ?Lacp $lacp = null,
                public ?Media $media = null,
                public ?Transceiver $transceiver = null,
                public ?bool $canHaveTransceiver = null,
            ) {
                parent::__construct($device, $source);
            }
        };
    }

    public function names(): array
    {
        return $this->names;
    }

    public function parents(): array
    {
        return $this->parents;
    }

    public function lags(): array
    {
        return $this->lags;
    }

    public function unattached(): array
    {
        return [];
    }

    public function neighbours(): array
    {
        return $this->neighbours;
    }

    public function vlans(Device $device): array
    {
        return [10 => new Vlan($device, 10, 'ten', [1], [2])];
    }

    public function macTable(Device $device, ?int $vlan = null): array
    {
        return [];
    }

    public function arpTable(Device $device): array
    {
        return [];
    }

    public function ipAddresses(): array
    {
        return [];
    }

    public function spanningTree(Device $device): ?SpanningTree
    {
        return null;
    }

    public function health(): Health
    {
        return new Health();
    }

    public function lastConfigChange(): ?ConfigChange
    {
        return null;
    }

    public function bgp(): ?Bgp
    {
        return $this->bgp;
    }

    public function inventory(Device $device): array
    {
        return [];
    }

    public function ospf(Device $device): ?Ospf
    {
        return null;
    }

    public function isis(Device $device): ?Isis
    {
        return null;
    }

    public function bfdSessions(Device $device): array
    {
        return [];
    }

    public function virtualRouters(Device $device): array
    {
        return [];
    }

    public function stack(): ?Stack
    {
        return null;
    }

    public function mlag(Device $device): ?Mlag
    {
        return null;
    }

    public function routeCount(): ?RouteCount
    {
        return null;
    }
}
