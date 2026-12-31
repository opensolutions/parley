<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * @internal
 */
final class MacAddress
{
    /**
     * @param string $macAddress With any separators, or none
     * @return string As in 00:1b:2c:3d:4e:5f
     */
    public static function normalise(string $macAddress): string
    {
        $macAddress = trim($macAddress);

        // some leave out leading zeros, as in 0:1b:2c:3d:4e:5f
        $hex = preg_match('/^[0-9a-f]{1,2}([:-][0-9a-f]{1,2}){5}$/i', $macAddress) === 1
            ? implode('', array_map(fn (string $byte) => str_pad($byte, 2, '0', STR_PAD_LEFT), preg_split('/[:-]/', $macAddress) ?: []))
            : str_replace([':', '-', '.', ' '], '', $macAddress);

        if (preg_match('/^[0-9a-f]{12}$/iD', $hex) !== 1) {
            throw new \InvalidArgumentException("Not a MAC address: $macAddress");
        }

        return implode(':', str_split(strtolower($hex), 2));
    }
}
