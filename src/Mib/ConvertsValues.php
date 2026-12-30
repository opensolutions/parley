<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Mib;

use OpenSolutions\Snmp\Type\PhysAddress;
use OpenSolutions\Snmp\Type\TimeTicks;
use OpenSolutions\Snmp\Value;

/**
 * Converts values to the PHP types used by the generated classes. These all return null if the device has no value.
 *
 * @internal
 */
trait ConvertsValues
{
    abstract protected function value(string $oid): ?Value;

    protected function int(string $oid): ?int
    {
        $value = $this->value($oid);

        return $value === null ? null : (int) $value->raw;
    }

    /**
     * @return int|numeric-string|null
     */
    protected function counter64(string $oid): int|string|null
    {
        $raw = $this->value($oid)?->raw;

        return is_float($raw) ? (int) $raw : $raw;
    }

    protected function string(string $oid): ?string
    {
        $value = $this->value($oid);

        return $value === null ? null : (string) $value->raw;
    }

    protected function bool(string $oid): ?bool
    {
        return match ($this->int($oid)) {
            1 => true,
            2 => false,
            default => null,
        };
    }

    /**
     * @template T of \BackedEnum
     * @param class-string<T> $enum
     * @return T|null Also null if the MIB does not define the value. The value itself is then available via raw().
     */
    protected function enum(string $oid, string $enum): ?\BackedEnum
    {
        $value = $this->int($oid);

        return $value === null ? null : $enum::tryFrom($value);
    }

    protected function physAddress(string $oid): ?PhysAddress
    {
        $bytes = $this->string($oid);

        return $bytes === null || $bytes === '' ? null : new PhysAddress($bytes);
    }

    protected function timeTicks(string $oid): ?TimeTicks
    {
        $ticks = $this->int($oid);

        return $ticks === null ? null : new TimeTicks($ticks);
    }
}
