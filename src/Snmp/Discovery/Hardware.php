<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Transceiver;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use Parley\Snmp\Mib\Table;

/**
 * ENTITY-MIB lists all of a device's hardware, including transceivers and their sensors, as a tree
 *
 * @internal
 */
final class Hardware
{
    private const string TRANSCEIVER = '/xcvr|transceiver|sfp|xfp|cfp|gbic|optic/i';

    /** @var Table<EntPhysicalEntry> */
    public readonly Table $parts;

    /** @var array<int, int>|null The ifIndex of parts which are interfaces, by entPhysicalIndex */
    private ?array $interfaces = null;

    /** @var array<int, EntPhysicalEntry>|null */
    private ?array $modules = null;

    public function __construct(private readonly Client $client, private readonly Discoverer $discoverer)
    {
        $this->parts = $client->mibs()->entityMib()->entPhysicalTable();
    }

    /**
     * @return array<int, EntPhysicalEntry> Transceivers by ifIndex
     */
    public function modules(): array
    {
        if ($this->modules === null) {
            $this->modules = [];
            foreach ($this->parts as $part) {
                if (self::isTransceiver($part)) {
                    foreach ($this->where($part) as [$ifIndex]) {
                        $this->modules[$ifIndex] ??= $part;
                    }
                }
            }
        }

        return $this->modules;
    }

    /**
     * Which interface a part is for and, if it is a sensor, which of its lanes
     *
     * @return list<array{int, int}> [ifIndex, lane]. A transceiver can be a number of interfaces if they are broken out.
     */
    public function where(EntPhysicalEntry $part): array
    {
        $text = self::describe($part);
        $lane = preg_match('/\b(?:lane|channel)\s*(\d+)/i', $text, $m) === 1 ? (int) $m[1] : 1;

        foreach ($this->withContainers($part) as $container) {
            if (isset($this->interfaces()[$container->index])) {
                return [[$this->interfaces()[$container->index], $lane]];
            }
        }

        // otherwise there is just its name. For example, DOM RX Power Sensor for Ethernet49/2.
        $names = $this->discoverer->names();

        // or, with Junos, its position. For example, QSFP+-40G-LR4 @ 0/0/1 is et-0/0/1 or, if broken out, xe-0/0/1:0, etc.
        if (preg_match('/ @ (\d+\/\d+\/\d+)\b/', $text, $m) === 1) {
            $position = '/^[a-z]+-' . preg_quote($m[1], '/') . '(:\d+)?$/';

            return array_values(array_map(
                fn (int $ifIndex) => [$ifIndex, 1],
                array_filter($names, fn (string|int $name) => preg_match($position, (string) $name) === 1, ARRAY_FILTER_USE_KEY),
            ));
        }

        foreach (preg_split('/[\s,()]+/', $text, flags: PREG_SPLIT_NO_EMPTY) as $word) {
            // as in, Xcvr for Ethernet1: model ...
            $word = rtrim($word, ':');
            if (isset($names[$word])) {
                return [[$names[$word], $lane]];
            }

            // Ethernet49 is the transceiver for Ethernet49/1, and for Ethernet49/2, etc. if they exist
            if (preg_match('/[a-z]\d+$/i', $word) === 1 && isset($names["$word/1"])) {
                $all = [];
                for ($i = 1; isset($names["$word/$i"]); $i++) {
                    $all[] = [$names["$word/$i"], $lane];
                }

                return $all;
            }

            // Ethernet49/2 is the second lane of Ethernet49/1 if it is not an interface itself
            if (preg_match('/^(.+)\/(\d+)$/', $word, $m) === 1 && isset($names["$m[1]/1"])) {
                return [[$names["$m[1]/1"], (int) $m[2]]];
            }
        }

        return [];
    }

    /**
     * What we know of a transceiver without its measurements
     */
    public static function transceiver(EntPhysicalEntry $module): Transceiver
    {
        return new Transceiver(
            vendor: self::text($module->mfgName),
            model: self::text($module->modelName),
            serialNumber: self::text($module->serialNum),
        );
    }

    public static function describe(EntPhysicalEntry $part): string
    {
        return "$part->descr $part->name";
    }

    /** These are often padded */
    public static function text(?string $text): ?string
    {
        $text = trim($text ?? '', " \0");

        return $text === '' ? null : $text;
    }

    public static function isTransceiver(EntPhysicalEntry $part): bool
    {
        // empty slots do not have a model, and sensors can have that of what they are in
        return preg_match(self::TRANSCEIVER, self::describe($part)) === 1
            && !in_array($part->class?->name, ['sensor', 'chassis', 'powerSupply', 'fan'], true)
            && self::text($part->modelName) !== null;
    }

    /**
     * @return array<int, int> The ifIndex of parts which are interfaces, by entPhysicalIndex
     */
    private function interfaces(): array
    {
        if ($this->interfaces === null) {
            $this->interfaces = [];
            foreach ($this->client->mibs()->entityMib()->entAliasMappingTable() as $mapping) {
                // these are the OID of an interface's ifIndex
                if (preg_match('/^1\.3\.6\.1\.2\.1\.2\.2\.1\.1\.([1-9]\d*)$/', $mapping->mappingIdentifier ?? '', $m) === 1) {
                    $this->interfaces[$mapping->entPhysicalIndex] ??= (int) $m[1];
                }
            }
        }

        return $this->interfaces;
    }

    /**
     * @return iterable<EntPhysicalEntry> The part, what it is in, what that is in and so on
     */
    private function withContainers(EntPhysicalEntry $part): iterable
    {
        yield $part;

        for ($i = 0; $i < 5 && $part->containedIn > 0; $i++) {
            $part = $this->parts->row($part->containedIn);
            yield $part;
        }
    }
}
