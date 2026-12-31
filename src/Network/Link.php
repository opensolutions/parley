<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * A cable between two devices
 */
final readonly class Link
{
    /**
     * @param NetworkInterface $from
     * @param Neighbour $neighbour What the first device says is at the other end
     * @param NetworkInterface|null $to The other end, if we could ask that device and it has the interface
     */
    public function __construct(public NetworkInterface $from, public Neighbour $neighbour, public ?NetworkInterface $to)
    {
    }
}
