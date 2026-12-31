<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Discovery;

use OpenSolutions\Parley\Network\Capability;
use OpenSolutions\Parley\Network\Neighbour;
use OpenSolutions\Parley\Network\NeighbourProtocol;

/**
 * From LLDP. EOS does not have CDP.
 *
 * @internal
 */
final class Neighbours
{
    /**
     * @return array<int, list<Neighbour>> By ifIndex
     */
    public static function find(Commands $commands, Discoverer $discoverer): array
    {
        $found = [];
        foreach ($commands->run('show lldp neighbors detail')['lldpNeighbors'] ?? [] as $name => $output) {
            $ifIndex = $discoverer->ifIndex($name);
            foreach ($ifIndex === null ? [] : $output['lldpNeighborInfo'] ?? [] as $neighbour) {
                $port = $neighbour['neighborInterfaceInfo'] ?? [];
                $portId = $port['interfaceId_v2'] ?? trim($port['interfaceId'] ?? '', '"');
                $isMac = ($neighbour['chassisIdType'] ?? '') === 'macAddress';
                $portIsMac = ($port['interfaceIdType'] ?? '') === 'macAddress';

                $found[$ifIndex][] = new Neighbour(
                    NeighbourProtocol::Lldp,
                    ($neighbour['systemName'] ?? '') ?: null,
                    // some, such as Junos, have a number as the ID and the name as the description
                    (self::isName($port['interfaceIdType'] ?? '') ? $portId : ($port['interfaceDescription'] ?? '')) ?: $portId ?: null,
                    ($port['interfaceDescription'] ?? '') ?: null,
                    ($neighbour['systemDescription'] ?? '') ?: null,
                    null,
                    isset($neighbour['chassisId']) ? ($isMac ? Discoverer::mac($neighbour['chassisId']) : $neighbour['chassisId']) : null,
                    array_values(array_filter(array_map(
                        fn (array $address) => filter_var($address['address'] ?? '', FILTER_VALIDATE_IP) ?: null,
                        $neighbour['managementAddresses'] ?? [],
                    ))),
                    self::capabilities($neighbour['systemCapabilities'] ?? []),
                    null,
                    $portId === '' ? null : ($portIsMac ? Discoverer::mac($portId) : $portId),
                );
            }
        }

        return $found;
    }

    private static function isName(string $type): bool
    {
        return in_array($type, ['interfaceName', 'interfaceAlias'], true);
    }

    /**
     * @param array<string, bool> $capabilities Whether each is in use
     * @return list<Capability>
     */
    private static function capabilities(array $capabilities): array
    {
        return array_values(array_filter(array_map(Capability::tryFrom(...), array_keys(array_filter($capabilities)))));
    }
}
