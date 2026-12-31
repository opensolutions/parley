<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Transport;

/**
 * With Cisco, MIBs from before VLANs have a copy for each VLAN
 */
interface VlanTransport extends Transport
{
    /**
     * The same device, but for one VLAN. With v1 and v2c, this is a community such as public@10. With v3 it is a context such as
     * vlan-10, which has to be in the device's config.
     */
    public function forVlan(int $vlan): Transport;
}
