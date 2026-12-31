<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp;

/**
 * A value as returned by a device, before a MIB gives it any meaning
 */
final readonly class Value
{
    /**
     * @param int|float|string $raw Integers, counters and time ticks are ints, except for 64 bit counters over
     *                              PHP_INT_MAX which are numeric strings. Octet strings are raw bytes. OIDs have no
     *                              leading dot.
     */
    public function __construct(public ValueType $type, public int|float|string $raw)
    {
    }

    public static function integer(ValueType $type, string $digits): self
    {
        // casting an integer which is too big would silently limit it to PHP_INT_MAX
        return new self($type, (string) (int) $digits === $digits ? (int) $digits : $digits);
    }
}
