<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * How many prefixes a session has for one address family. Anything that the device does not say is null.
 */
final readonly class BgpPrefixes
{
    /**
     * @param int|null $received Before any filters
     */
    public function __construct(public ?int $received, public ?int $accepted, public ?int $advertised)
    {
    }
}
