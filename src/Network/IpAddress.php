<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * An interface's IP address. As a string, this is as in 192.0.2.1/24.
 */
final readonly class IpAddress implements \Stringable, \JsonSerializable
{
    public function __construct(public string $address, public ?int $prefixLength = null)
    {
    }

    public function isIpv6(): bool
    {
        return str_contains($this->address, ':');
    }

    public function __toString(): string
    {
        return $this->address . ($this->prefixLength === null ? '' : "/$this->prefixLength");
    }

    public function jsonSerialize(): string
    {
        return (string) $this;
    }
}
