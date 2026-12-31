<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Mib;

use OpenSolutions\Parley\Snmp\Exception\SnmpException;

/**
 * Converts between table indexes and the OID suffixes which represent them (RFC 2578, section 7.7)
 *
 * The types are:
 *
 * - int;
 * - ip;
 * - string and oid: preceded by their length;
 * - string:n: a string of n bytes, with no length;
 * - string:implied and oid:implied: the last part of an index, with no length;
 * - inet: an IP address, after an int with its type and preceded by its length. Some devices leave out the length.
 *
 * @internal
 */
final class Index
{
    /** In bytes, by InetAddressType. The last two have a zone. */
    private const array ADDRESS_LENGTHS = [1 => 4, 2 => 16, 3 => 8, 4 => 20];

    /**
     * @param list<string> $types
     * @return list<int|string>
     */
    public static function decode(array $types, string $index): array
    {
        $ids = array_map(intval(...), explode('.', $index));

        $parts = self::parts($types, $ids, true);
        if ($parts === null && in_array('inet', $types, true)) {
            $parts = self::parts($types, $ids, false);
        }

        return $parts ?? throw new SnmpException("Table index $index is not of the form " . implode(', ', $types));
    }

    /**
     * @param list<string> $types
     * @param list<int> $ids
     * @param bool $hasLengths Whether IP addresses have their length first
     * @return list<int|string>|null
     */
    private static function parts(array $types, array $ids, bool $hasLengths): ?array
    {
        $parts = [];
        foreach ($types as $position => $type) {
            [$name, $size] = explode(':', $type) + [1 => null];

            if ($name === 'int') {
                $length = 1;
            } elseif ($name === 'ip') {
                $length = 4;
            } elseif ($name === 'inet' && !$hasLengths) {
                $length = self::ADDRESS_LENGTHS[$parts[$position - 1] ?? 0] ?? null;
            } elseif ($size === null) {
                $length = array_shift($ids);
            } else {
                $length = $size === 'implied' ? count($ids) : (int) $size;
            }

            if ($length === null || $length > count($ids)) {
                return null;
            }

            $part = array_splice($ids, 0, $length);
            $parts[] = match ($name) {
                'int' => $part[0],
                'string', 'inet' => implode('', array_map(chr(...), $part)),
                default => implode('.', $part),
            };
        }

        // the first number of an address could be mistaken for its length, but there would then be the wrong number of others
        return $ids !== [] && in_array('inet', $types, true) ? null : $parts;
    }

    /**
     * @param list<string> $types
     * @param list<int|string> $parts
     */
    public static function encode(array $types, array $parts): string
    {
        $ids = [];

        foreach ($types as $i => $type) {
            [$name, $size] = explode(':', $type) + [1 => null];

            $part = match ($name) {
                'int' => [$parts[$i]],
                'string', 'inet' => $parts[$i] === '' ? [] : array_map(ord(...), str_split((string) $parts[$i])),
                default => explode('.', (string) $parts[$i]),
            };

            if ($size === null && in_array($name, ['string', 'oid', 'inet'], true)) {
                array_unshift($part, count($part));
            }

            array_push($ids, ...$part);
        }

        return implode('.', $ids);
    }
}
