<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

/**
 * Lists of ports, VLANs, etc. are strings of bytes with one bit for each. The first is the most significant bit.
 *
 * @internal
 */
final class Bits
{
    /**
     * @param int $first The number of the first bit
     * @return list<int> The numbers of those which are set
     */
    public static function decode(?string $bytes, int $first): array
    {
        $set = [];
        foreach (str_split($bytes ?? '') as $i => $byte) {
            for ($bit = 0, $value = ord($byte); $value !== 0; $bit++, $value = ($value << 1) & 0xFF) {
                if (($value & 0x80) !== 0) {
                    $set[] = $first + 8 * $i + $bit;
                }
            }
        }

        return $set;
    }
}
