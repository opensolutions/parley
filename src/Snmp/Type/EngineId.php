<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Type;

/**
 * The unique identifier of a device's SNMP agent
 */
final readonly class EngineId implements \Stringable, \JsonSerializable
{
    public function __construct(public string $bytes)
    {
    }

    /**
     * @return string In hex. For example: 80001f8880bb47e408a825356b00000000
     */
    public function __toString(): string
    {
        return bin2hex($this->bytes);
    }

    public function jsonSerialize(): string
    {
        return (string) $this;
    }
}
