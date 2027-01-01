<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * A pair of switches which look like one to whatever has a LAG to both of them. Cisco calls this vPC. Anything that the device does not say
 * is null.
 */
final readonly class Mlag
{
    /**
     * @param string|null $domain
     * @param bool|null $isPeerUp Whether it can reach the other switch
     * @param NetworkInterface|null $peerLink What joins the two switches
     * @param bool|null $isConsistent Whether the config of the two switches agree
     * @param array<int, MlagInterface> $interfaces By ID
     */
    public function __construct(
        public ?string $domain,
        public ?bool $isPeerUp,
        public ?string $peerAddress = null,
        public ?NetworkInterface $peerLink = null,
        public ?bool $isPeerLinkUp = null,
        public ?bool $isConsistent = null,
        public array $interfaces = [],
    ) {
    }
}
