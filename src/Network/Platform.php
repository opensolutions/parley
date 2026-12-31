<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What a device is and what it runs. Anything that we could not find out is null.
 */
final readonly class Platform
{
    /**
     * @param string|null $vendor For example: Juniper Networks
     * @param string|null $model For example: EX4600-40F
     * @param string|null $os For example: JUNOS
     * @param string|null $osVersion For example: 20.4R3.8
     * @param \DateTimeImmutable|null $osDate When the operating system was built, in PHP's default timezone. If the device does
     *                                        not say what timezone it was in then that is assumed to be the same.
     * @param string|null $serialNumber Of the chassis or, for a stack, of its first member
     */
    public function __construct(
        public ?string $vendor = null,
        public ?string $model = null,
        public ?string $os = null,
        public ?string $osVersion = null,
        public ?\DateTimeImmutable $osDate = null,
        public ?string $serialNumber = null,
    ) {
    }
}
