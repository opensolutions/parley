<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\Media;
use OpenSolutions\Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;

/**
 * From what a device calls its transceivers, for those which do not support MAU-MIB
 *
 * @internal
 */
final class HardwareMedia implements Media
{
    public ?string $type {
        get => MediaType::fromDescription($this->rawType ?? '');
    }

    public ?string $rawType {
        get => Hardware::text($this->module->descr);
    }

    public null $status {
        get => null;
    }

    public null $available {
        get => null;
    }

    public null $jack {
        get => null;
    }

    public null $autoNegotiationSupported {
        get => null;
    }

    public null $autoNegotiationEnabled {
        get => null;
    }

    public function __construct(private readonly EntPhysicalEntry $module)
    {
    }
}
