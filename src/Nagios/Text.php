<?php

declare(strict_types=1);

namespace Parley\Nagios;

use Parley\Network\NetworkInterface;

/**
 * @internal
 */
final class Text
{
    /**
     * What devices and others say can have anything in it. New lines, and the | which is before performance data, mean something to Nagios.
     */
    public static function clean(string $text): string
    {
        if (preg_match('//u', $text) !== 1) {
            $text = (string) preg_replace('/[\x80-\xFF]/', '?', $text);
        }

        return trim((string) preg_replace(['/[\x00-\x1F\x7F]+/', '/\|/'], [' ', '/'], $text));
    }

    /** For example: 2 fans */
    public static function count(int $count, string $one, ?string $many = null): string
    {
        return "$count " . ($count === 1 ? $one : $many ?? "{$one}s");
    }

    /** The two biggest units. For example: 3 days 2 hours */
    public static function duration(float $seconds): string
    {
        $seconds = (int) round($seconds);
        $parts = [];
        foreach (['day' => 86400, 'hour' => 3600, 'minute' => 60, 'second' => 1] as $unit => $size) {
            if ($seconds >= $size || $parts !== []) {
                $count = intdiv($seconds, $size);
                $seconds %= $size;
                $parts[] = $count === 0 ? '' : self::count($count, $unit);
                if (count($parts) === 2) {
                    break;
                }
            }
        }

        return trim(implode(' ', $parts)) ?: '0 seconds';
    }

    /** With its description, if it has one. For example: xe-0/0/1 (to core1) */
    public static function interface(NetworkInterface $interface): string
    {
        $alias = self::clean($interface->alias ?? '');

        return ($interface->name ?? "ifIndex $interface->ifIndex") . ($alias === '' ? '' : " ($alias)");
    }

    /** Without more decimal places than it needs. For example: 2, 2.5 or 0.03 */
    public static function number(float $number): string
    {
        return rtrim(rtrim(sprintf('%.' . (abs($number) < 1 ? 3 : 2) . 'F', $number), '0'), '.') ?: '0';
    }
}
