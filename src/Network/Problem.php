<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * Something wrong with a device. See Device::problems().
 */
final readonly class Problem implements \Stringable
{
    /**
     * @param string $description For a person to read, and so the words can change. For example: Ethernet8: light received is -33.98 dBm
     * @param NetworkInterface|null $interface Null if this is not about an interface
     */
    public function __construct(
        public ProblemKind $kind,
        public Severity $severity,
        public string $description,
        public ?NetworkInterface $interface = null,
    ) {
    }

    public function __toString(): string
    {
        return $this->description;
    }
}
