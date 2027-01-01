<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * A part of a device. Its serial number is what a vendor needs in order to replace it. Anything that the device does not say is null.
 */
final readonly class InventoryItem
{
    /**
     * @param string $name What it is, or where, as the vendor puts it. For example: PowerSupply1
     * @param string|null $partNumber If the vendor has these as well as models. For example: 740-041741
     * @param string|null $revision Of the hardware
     * @param NetworkInterface|null $interface If it is a transceiver, the port that it is in, or the first of them if that is broken out
     */
    public function __construct(
        public InventoryKind $kind,
        public string $name,
        public ?string $model = null,
        public ?string $serialNumber = null,
        public ?string $vendor = null,
        public ?string $partNumber = null,
        public ?string $revision = null,
        public ?string $firmware = null,
        public ?NetworkInterface $interface = null,
    ) {
    }
}
