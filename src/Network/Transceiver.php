<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What a transceiver says about itself, including what it measures. Also known as DOM or DDM.
 */
final readonly class Transceiver
{
    /**
     * @param Reading|null $temperature In Celsius
     * @param Reading|null $voltage In volts
     * @param list<Lane> $lanes In order. Empty if it does not measure light, such as those which are copper.
     */
    public function __construct(
        public ?Reading $temperature = null,
        public ?Reading $voltage = null,
        public array $lanes = [],
        public ?string $vendor = null,
        public ?string $model = null,
        public ?string $serialNumber = null,
    ) {
    }
}
