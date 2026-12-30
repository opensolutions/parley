<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Mib;

use OpenSolutions\Snmp\Exception\SnmpException;

/**
 * Converts between table indexes and the OID suffixes which represent them (RFC 2578, section 7.7)
 *
 * The types are:
 *
 * - int;
 * - ip;
 * - string and oid: preceded by their length;
 * - string:n: a string of n bytes, with no length;
 * - string:implied and oid:implied: the last part of an index, with no length.
 *
 * @internal
 */
final class Index
{
    /**
     * @param list<string> $types
     * @return list<int|string>
     */
    public static function decode(array $types, string $index): array
    {
        $ids = array_map(intval(...), explode('.', $index));
        $parts = [];

        foreach ($types as $type) {
            [$name, $size] = explode(':', $type) + [1 => null];

            if ($name === 'int') {
                $length = 1;
            } elseif ($name === 'ip') {
                $length = 4;
            } elseif ($size === null) {
                $length = array_shift($ids);
            } else {
                $length = $size === 'implied' ? count($ids) : (int) $size;
            }

            if ($length === null || $length > count($ids)) {
                throw new SnmpException("Table index $index is not of the form " . implode(', ', $types));
            }

            $part = array_splice($ids, 0, $length);
            $parts[] = match ($name) {
                'int' => $part[0],
                'string' => implode('', array_map(chr(...), $part)),
                default => implode('.', $part),
            };
        }

        return $parts;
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
                'string' => $parts[$i] === '' ? [] : array_map(ord(...), str_split((string) $parts[$i])),
                default => explode('.', (string) $parts[$i]),
            };

            if ($size === null && ($name === 'string' || $name === 'oid')) {
                array_unshift($part, count($part));
            }

            array_push($ids, ...$part);
        }

        return implode('.', $ids);
    }
}
