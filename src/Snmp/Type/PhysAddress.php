<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Type;

/**
 * A physical address, which is a MAC address for most types of interface
 */
final readonly class PhysAddress implements \Stringable, \JsonSerializable
{
    public function __construct(public string $bytes)
    {
    }

    /**
     * @return string For example: 00:1b:2c:3d:4e:5f
     */
    public function __toString(): string
    {
        return implode(':', str_split(bin2hex($this->bytes), 2));
    }

    public function jsonSerialize(): string
    {
        return (string) $this;
    }
}
