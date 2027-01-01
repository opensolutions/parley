<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * How many prefixes a session has for one address family. Anything that the device does not say is null.
 */
final readonly class BgpPrefixes
{
    /** How much of the limit has been used, or null if there is none. This can be more than 100 if it is only a warning. */
    public ?float $percentOfLimit;

    /**
     * @param int|null $received Before any filters
     * @param int|null $limit How many the device's config lets the peer send. Most devices shut the session down if there are more. This is also
     *                        null if there is no limit.
     * @param int|null $warnAt The percentage of the limit that the device itself warns at
     */
    public function __construct(
        public ?int $received,
        public ?int $accepted,
        public ?int $advertised,
        public ?int $limit = null,
        public ?int $warnAt = null,
    ) {
        $used = $received ?? $accepted;
        $this->percentOfLimit = $used === null || $limit === null || $limit <= 0 ? null : round(100 * $used / $limit, 1);
    }
}
