<?php

declare(strict_types=1);

namespace Parley\Eapi\Discovery;

use Parley\Network\Device;
use Parley\Network\Mlag;
use Parley\Network\MlagInterface;

/**
 * @internal
 */
final class Mlags
{
    public static function find(Commands $commands, Discoverer $discoverer, Device $device): ?Mlag
    {
        $mlag = $commands->run('show mlag');
        if (in_array($mlag['state'] ?? 'disabled', ['disabled', ''], true)) {
            return null;
        }

        $interfaces = [];
        foreach ($commands->run('show mlag interfaces')['interfaces'] ?? [] as $id => $interface) {
            $ifIndex = $discoverer->ifIndex($interface['localInterface'] ?? '');
            $status = $interface['status'] ?? '';
            $interfaces[(int) $id] = new MlagInterface(
                (int) $id,
                $ifIndex === null ? null : $device->linked($ifIndex),
                self::isUp($interface['localInterfaceStatus'] ?? null) ?? ($status === 'active-full' ? true : null),
                self::isUp($interface['peerInterfaceStatus'] ?? null) ?? ($status === 'active-full' ? true : null),
            );
        }
        ksort($interfaces);

        $peerLink = $discoverer->ifIndex($mlag['peerLink'] ?? '');

        return new Mlag(
            ($mlag['domainId'] ?? '') ?: null,
            isset($mlag['negStatus']) ? $mlag['state'] === 'active' && $mlag['negStatus'] === 'connected' : $mlag['state'] === 'active',
            ($mlag['peerAddress'] ?? '') ?: null,
            $peerLink === null ? null : $device->linked($peerLink),
            self::isUp($mlag['peerLinkStatus'] ?? null),
            match ($mlag['configSanity'] ?? null) {
                'consistent' => true,
                'inconsistent' => false,
                default => null,
            },
            $interfaces,
        );
    }

    private static function isUp(?string $status): ?bool
    {
        return match ($status) {
            'up' => true,
            null, '', 'unknown' => null,
            default => false,
        };
    }
}
