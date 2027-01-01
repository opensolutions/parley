<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * The state of a device's hardware. A list is empty if the device does not say. See also NetworkInterface::$transceiver.
 */
final readonly class Health
{
    /**
     * @param list<Temperature> $temperatures
     * @param list<HardwarePart> $fans
     * @param list<HardwarePart> $powerSupplies
     * @param list<Processor> $processors
     * @param list<Memory> $memory
     * @param list<Alarm> $alarms
     * @param list<HardwareTable> $tables
     * @param list<Disk> $disks
     */
    public function __construct(
        public array $temperatures = [],
        public array $fans = [],
        public array $powerSupplies = [],
        public array $processors = [],
        public array $memory = [],
        public array $alarms = [],
        public array $tables = [],
        public array $disks = [],
    ) {
    }

    /**
     * Fans and power supplies which have failed or have a warning. Those which are off or absent are not included, as that can be
     * on purpose. For everything that is wrong with the device see Device::problems().
     *
     * @return list<HardwarePart>
     */
    public function problems(): array
    {
        return array_values(array_filter(
            [...$this->fans, ...$this->powerSupplies],
            fn (HardwarePart $part) => in_array($part->status, [HardwareStatus::Warning, HardwareStatus::Failed], true),
        ));
    }
}
