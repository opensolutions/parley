<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * What a device says about itself. Anything that it does not have is null.
 */
final readonly class System
{
    /**
     * @param string|null $name Usually the host name
     * @param string|null $description Usually includes the model and software version
     * @param int|null $uptime In seconds. With SNMP this is since its agent, rather than necessarily the device, started. For a
     *                         few devices it starts again from zero after about 497 days.
     * @param string|null $contact Who is responsible for the device
     * @param string|null $location Where the device is
     */
    public function __construct(
        public ?string $name,
        public ?string $description,
        public ?int $uptime,
        public ?string $contact,
        public ?string $location,
    ) {
    }
}
