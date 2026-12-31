<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

/**
 * There is just one spanning tree on most devices, but there can be one for each VLAN or, with MSTP, for each group of them
 */
final readonly class StpInstance
{
    /**
     * @param int $id With PVST, the VLAN. With MSTP, the instance. Otherwise zero.
     * @param list<int>|null $vlans Those which use this, if the device says
     * @param array<int, StpPort> $ports By ifIndex
     */
    public function __construct(public int $id, public ?array $vlans, public array $ports)
    {
    }
}
