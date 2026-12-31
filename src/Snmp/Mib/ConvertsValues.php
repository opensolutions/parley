<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Mib;

use OpenSolutions\Parley\Snmp\Type\EngineId;
use OpenSolutions\Parley\Snmp\Type\PhysAddress;
use OpenSolutions\Parley\Snmp\Type\TimeTicks;
use OpenSolutions\Parley\Snmp\Value;

/**
 * Converts values to PHP types. These all return null if the device has no value.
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

    /**
     * The first bit is the most significant one of the first byte
     *
     * @template T of \BackedEnum
     * @param class-string<T> $enum
     * @return list<T>|null The bits which are set and that the MIB defines
     */
    protected function bits(string $oid, string $enum): ?array
    {
        $bytes = $this->string($oid);
        if ($bytes === null) {
            return null;
        }

        return array_values(array_filter($enum::cases(), function (\BackedEnum $case) use ($bytes): bool {
            $byte = ord($bytes[intdiv($case->value, 8)] ?? "\0");

            return ($byte & (0x80 >> $case->value % 8)) !== 0;
        }));
    }

    protected function physAddress(string $oid): ?PhysAddress
    {
        $bytes = $this->string($oid);

        return $bytes === null || $bytes === '' ? null : new PhysAddress($bytes);
    }

    /**
     * If the device does not say what time zone it is in, this uses PHP's
     */
    protected function dateAndTime(string $oid): ?\DateTimeImmutable
    {
        $bytes = $this->string($oid);
        if ($bytes === null || !in_array(strlen($bytes), [8, 11], true)) {
            return null;
        }

        $t = unpack('nyear/Cmonth/Cday/Chour/Cminute/Csecond/Ctenth', $bytes);
        if (!checkdate($t['month'], $t['day'], $t['year'])) {
            return null; // usually all zeros, meaning never or unknown
        }

        $time = sprintf('%04d-%02d-%02d %02d:%02d:%02d.%d', $t['year'], $t['month'], $t['day'], $t['hour'], $t['minute'], $t['second'], $t['tenth']);
        $zone = strlen($bytes) === 11 ? sprintf('%s%02d:%02d', $bytes[8], ord($bytes[9]), ord($bytes[10])) : '';

        return new \DateTimeImmutable($time . $zone);
    }

    protected function engineId(string $oid): ?EngineId
    {
        $bytes = $this->string($oid);

        return $bytes === null || $bytes === '' ? null : new EngineId($bytes);
    }

    protected function timeTicks(string $oid): ?TimeTicks
    {
        $ticks = $this->int($oid);

        return $ticks === null ? null : new TimeTicks($ticks);
    }
}
