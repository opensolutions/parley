<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

/**
 * @internal
 */
final class Address
{
    /**
     * @param string|null $bytes As in InetAddress. IPv6 addresses can also have a zone, which we leave out.
     */
    public static function ip(?string $bytes): ?string
    {
        $bytes = match (strlen($bytes ?? '')) {
            4, 16 => $bytes,
            8, 20 => substr((string) $bytes, 0, -4),
            default => null,
        };

        return $bytes === null ? null : (inet_ntop($bytes) ?: null);
    }

    /**
     * @param string $bytes A MAC address
     */
    public static function mac(string $bytes): string
    {
        return implode(':', str_split(bin2hex($bytes), 2));
    }

    /**
     * @param string|null $mask For example: 255.255.255.0
     */
    public static function prefixLength(?string $mask): ?int
    {
        $number = ip2long($mask ?? '');

        // which is of everything, and so some have this if they do not know
        return $number === false || $number === 0 ? null : substr_count(decbin($number), '1');
    }
}
