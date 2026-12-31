<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * A network, found by asking each device for its neighbours. For example:
 *
 *     $network = Topology::discover($switch, function (Neighbour $neighbour) {
 *         return $neighbour->is(Capability::Bridge) ? Client::v2c($neighbour->addresses[0], 'public')->device() : null;
 *     });
 */
final readonly class Topology
{
    /**
     * @param array<string, Device> $devices Those which we could ask, by name. This is their host name without any domain, and in
     *                                       lower case.
     * @param list<Link> $links Each just once, including those to devices that we could not ask
     */
    private function __construct(public array $devices, public array $links)
    {
    }

    /**
     * @param \Closure(Neighbour): ?Device $connect How to connect to a neighbour, or null to leave it out. This is called once for
     *                                              each name. Exceptions are not caught, so that you decide what to do about a
     *                                              device which does not answer. Note that connecting does not itself send
     *                                              anything: to find out if a device answers, use its name.
     * @param int $limit The most devices to ask, in case the network is bigger than you thought
     */
    public static function discover(Device $start, \Closure $connect, int $limit = 1000): self
    {
        $devices = [Neighbour::key($start->name) => $start];
        $asked = $devices;
        $found = [];

        // this also visits those which are added as we go
        for ($i = 0; $i < count($devices); $i++) {
            $device = $devices[array_keys($devices)[$i]];

            foreach ($device->interfaces as $interface) {
                foreach ($interface->neighbours as $neighbour) {
                    $key = Neighbour::key($neighbour->name);
                    if ($key !== '' && !array_key_exists($key, $asked) && count($devices) < $limit) {
                        $asked[$key] = $connect($neighbour);
                        if ($asked[$key] !== null) {
                            $devices[$key] = $asked[$key];
                        }
                    }
                    $found[] = [$interface, $neighbour, $key];
                }
            }
        }

        $links = $seen = [];
        foreach ($found as [$from, $neighbour, $key]) {
            $device = $devices[$key] ?? null;
            $to = $neighbour->port === null ? null : $device?->findInterface($neighbour->port);
            // with Junos, the only certain thing is the ifIndex
            if (ctype_digit($neighbour->portId ?? '')) {
                $to ??= $device?->findInterface((int) $neighbour->portId);
            }

            // both ends tell us of the same link
            if ($to !== null) {
                $ends = [self::end($from), self::end($to)];
                sort($ends);
                if (isset($seen[implode(' ', $ends)])) {
                    continue;
                }
                $seen[implode(' ', $ends)] = true;
            }
            $links[] = new Link($from, $neighbour, $to);
        }

        return new self($devices, $links);
    }

    private static function end(NetworkInterface $interface): string
    {
        return spl_object_id($interface->device) . ':' . $interface->ifIndex;
    }
}
