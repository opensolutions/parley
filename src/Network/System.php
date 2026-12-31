<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Network;

use OpenSolutions\Snmp\Type\TimeTicks;

/**
 * What a device says about itself. Anything that it does not have is null.
 */
final readonly class System
{
    /**
     * @param string|null $name Usually the host name
     * @param string|null $description Usually includes the model and software version
     * @param string|null $objectId The vendor's OID for this type of device
     * @param TimeTicks|null $uptime Since the SNMP agent, rather than necessarily the device, started. Wraps after about
     *                               497 days.
     * @param string|null $contact Who is responsible for the device
     * @param string|null $location Where the device is
     * @param int|null $services A sum of 2^(L-1) for each layer L that the device works at. For example, 6 is layers 2 and 3.
     */
    public function __construct(
        public ?string $name,
        public ?string $description,
        public ?string $objectId,
        public ?TimeTicks $uptime,
        public ?string $contact,
        public ?string $location,
        public ?int $services,
    ) {
    }
}
