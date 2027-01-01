<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Device;
use Parley\Network\InventoryItem;
use Parley\Network\InventoryKind;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;
use Parley\Snmp\Mib\TimetraChassisMib\TmnxHwClass;

/**
 * The parts of a device which have a serial number, from ENTITY-MIB. Nokia has its own.
 *
 * @internal
 */
final class Inventory
{
    /** What Junos has as the serial number of something that cannot be removed, and the version of what has none */
    private const array NONE = ['BUILTIN', '0.0', 'N/A', 'NA'];

    /**
     * @return list<InventoryItem>
     */
    public static function find(Client $client, Discoverer $discoverer, Device $device): array
    {
        $parts = $discoverer->isFrom(Discoverer::NOKIA) ? self::nokia($client) : [];
        if ($parts === []) {
            foreach ($discoverer->hardware()->parts as $part) {
                $item = self::item($discoverer, $part);
                if ($item !== null) {
                    $parts[] = $item;
                }
            }
        }

        // some only have the device's own somewhere else
        $platform = $discoverer->platform();
        if ($platform->serialNumber !== null && !array_any($parts, fn (InventoryItem $part) => $part->kind === InventoryKind::Chassis)) {
            array_unshift($parts, new InventoryItem(InventoryKind::Chassis, 'Chassis', $platform->model, $platform->serialNumber, $platform->vendor));
        }

        return [...self::unique($parts), ...self::transceivers($discoverer, $device)];
    }

    /** Null if this is not a part that we want: transceivers are separate */
    private static function item(Discoverer $discoverer, EntPhysicalEntry $part): ?InventoryItem
    {
        $isJuniper = $discoverer->isFrom(Discoverer::JUNIPER);
        $kind = match ($part->class?->name) {
            'chassis' => InventoryKind::Chassis,
            'powerSupply' => InventoryKind::PowerSupply,
            'fan' => InventoryKind::Fan,
            'storageDrive' => InventoryKind::Storage,
            'module', 'container', 'backplane', 'other', 'cpu' => InventoryKind::Module,
            default => null,
        };
        $serialNumber = self::text($part->serialNum);
        if ($kind === null || $serialNumber === null || Hardware::isTransceiver($part) && !self::isCard($discoverer, $part)) {
            return null;
        }

        [$name, $description, $model] = [Hardware::text($part->name), Hardware::text($part->descr), self::text($part->modelName)];

        return new InventoryItem(
            $kind,
            // Junos has what it is as the name, and where it is as the description
            ($isJuniper ? $description ?? $name : $name ?? $description) ?? "Part $part->index",
            $isJuniper ? $name : $model,
            $serialNumber,
            Hardware::text($part->mfgName),
            $isJuniper ? $model : null,
            self::text($part->hardwareRev),
            self::text($part->firmwareRev),
        );
    }

    /**
     * @return list<InventoryItem>
     */
    private static function nokia(Client $client): array
    {
        $parts = [];
        foreach ($client->mibs()->timetraChassisMib()->tmnxHwTable()->valid() as $row) {
            $serialNumber = self::text($row->serialNumber);
            if ($serialNumber !== null) {
                $parts[] = new InventoryItem(
                    match ($row->class) {
                        TmnxHwClass::physChassis => InventoryKind::Chassis,
                        TmnxHwClass::powerSupply, TmnxHwClass::pcm => InventoryKind::PowerSupply,
                        TmnxHwClass::fan => InventoryKind::Fan,
                        TmnxHwClass::flashDiskModule => InventoryKind::Storage,
                        default => InventoryKind::Module,
                    },
                    Hardware::text($row->name) ?? "Part $row->index",
                    serialNumber: $serialNumber,
                    vendor: 'Nokia',
                    partNumber: self::text($row->mfgBoardNumber),
                );
            }
        }

        return $parts;
    }

    /**
     * A device which is all one piece can list it as a chassis, a line card and more. Those have the same serial number, and we want
     * just the first.
     *
     * @param list<InventoryItem> $parts
     * @return list<InventoryItem>
     */
    private static function unique(array $parts): array
    {
        $unique = [];
        foreach ($parts as $part) {
            $first = $unique[$part->serialNumber] ?? null;
            $unique[$part->serialNumber] = $first === null ? $part : new InventoryItem(
                $first->kind,
                $first->name,
                $first->model ?? $part->model,
                $first->serialNumber,
                $first->vendor ?? $part->vendor,
                $first->partNumber ?? $part->partNumber,
                $first->revision ?? $part->revision,
                $first->firmware ?? $part->firmware,
            );
        }

        return array_values($unique);
    }

    /**
     * @return list<InventoryItem>
     */
    private static function transceivers(Discoverer $discoverer, Device $device): array
    {
        $found = [];
        foreach ($discoverer->hardware()->parts as $module) {
            // an empty slot does not have a serial number
            if (Hardware::isTransceiver($module) && self::text($module->serialNum) !== null && !self::isCard($discoverer, $module)) {
                // there can be a number of interfaces if it is broken out
                $ifIndex = $discoverer->hardware()->where($module)[0][0] ?? null;
                $found[] = [$ifIndex, Hardware::transceiver($module), self::text($module->hardwareRev), self::text($module->firmwareRev), $module];
            }
        }

        // those which are not in ENTITY-MIB, or where only their sensors are
        if ($found === []) {
            foreach ($device->interfaces->physical() as $ifIndex => $if) {
                $transceiver = $if->transceiver;
                if ($transceiver?->serialNumber !== null) {
                    $found[$transceiver->serialNumber] ??= [$ifIndex, $transceiver, null, null, null];
                }
            }
        }

        $items = [];
        foreach ($found as [$ifIndex, $transceiver, $revision, $firmware, $module]) {
            $interface = $ifIndex === null ? null : $device->linked($ifIndex);
            $items[] = new InventoryItem(
                InventoryKind::Transceiver,
                $interface->name ?? Hardware::text($module?->name) ?? Hardware::text($module?->descr) ?? 'Transceiver',
                self::text($transceiver->model),
                $transceiver->serialNumber,
                $transceiver->vendor,
                null,
                $revision,
                $firmware,
                $interface,
            );
        }

        return $items;
    }

    /** A line card can say what type of transceivers are for it, but is not in an interface itself */
    private static function isCard(Discoverer $discoverer, EntPhysicalEntry $part): bool
    {
        return in_array($part->class?->name, ['module', 'container'], true) && $discoverer->hardware()->where($part) === [];
    }

    private static function text(?string $text): ?string
    {
        $text = Hardware::text($text);

        return $text === null || in_array($text, self::NONE, true) ? null : $text;
    }
}
