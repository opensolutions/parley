<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * A fan or a power supply
 */
final readonly class HardwarePart
{
    /**
     * @param HardwareStatus|null $status Null if the device does not say
     * @param int|null $speed If this is a fan, in RPM
     */
    public function __construct(public string $name, public ?HardwareStatus $status, public ?int $speed = null)
    {
    }
}
