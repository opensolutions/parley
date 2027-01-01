<?php

declare(strict_types=1);

namespace Parley\Eapi\Discovery;

use Parley\Network\Device;
use Parley\Network\InventoryItem;
use Parley\Network\InventoryKind;

/**
 * @internal
 */
final class Inventory
{
    /**
     * @return list<InventoryItem>
     */
    public static function find(Commands $commands, Discoverer $discoverer, Device $device): array
    {
        $inventory = $commands->run('show inventory');

        $chassis = $inventory['systemInformation'] ?? [];
        $parts = [[InventoryKind::Chassis, $chassis['description'] ?? 'Chassis', $chassis]];
        foreach ($inventory['cardSlots'] ?? [] as $slot => $card) {
            $parts[] = [InventoryKind::Module, (string) $slot, $card];
        }
        foreach ($inventory['powerSupplySlots'] ?? [] as $slot => $supply) {
            $parts[] = [InventoryKind::PowerSupply, "PowerSupply$slot", $supply];
        }
        foreach ($inventory['fanTraySlots'] ?? [] as $slot => $tray) {
            $parts[] = [InventoryKind::Fan, "Fan Tray $slot", $tray];
        }
        foreach ($inventory['storageSerials'] ?? [] as $storage) {
            $parts[] = [InventoryKind::Storage, $storage['mount'] ?? 'Storage', $storage];
        }

        $items = [];
        foreach ($parts as [$kind, $name, $part]) {
            $serialNumber = self::text($part['serialNum'] ?? null);
            if ($serialNumber !== null) {
                $items[] = new InventoryItem(
                    $kind,
                    $name,
                    self::text($part['modelName'] ?? $part['model'] ?? $part['name'] ?? null),
                    $serialNumber,
                    self::text($part['mfgName'] ?? null) ?? ($kind === InventoryKind::Chassis ? 'Arista' : null),
                    revision: self::text($part['hardwareRev'] ?? null),
                    firmware: self::text($part['firmwareRev'] ?? null),
                );
            }
        }

        foreach ($inventory['xcvrSlots'] ?? [] as $slot => $transceiver) {
            if (self::text($transceiver['modelName'] ?? null) !== null) {
                $ifIndex = $discoverer->ifIndex("Ethernet$slot") ?? $discoverer->ifIndex("Ethernet$slot/1");
                $interface = $ifIndex === null ? null : $device->linked($ifIndex);
                $items[] = new InventoryItem(
                    InventoryKind::Transceiver,
                    $interface->name ?? "Ethernet$slot",
                    self::text($transceiver['modelName']),
                    self::text($transceiver['serialNum'] ?? null),
                    self::text($transceiver['mfgName'] ?? null),
                    revision: self::text($transceiver['hardwareRev'] ?? null),
                    interface: $interface,
                );
            }
        }

        return $items;
    }

    private static function text(?string $text): ?string
    {
        $text = trim($text ?? '');

        return in_array($text, ['', 'N/A'], true) ? null : $text;
    }
}
