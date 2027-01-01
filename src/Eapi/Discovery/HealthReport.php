<?php

declare(strict_types=1);

namespace Parley\Eapi\Discovery;

use Parley\Network\Disk;
use Parley\Network\HardwarePart;
use Parley\Network\HardwareStatus;
use Parley\Network\HardwareTable;
use Parley\Network\Health;
use Parley\Network\Memory;
use Parley\Network\Processor;
use Parley\Network\Reading;
use Parley\Network\Temperature;

/**
 * @internal
 */
final class HealthReport
{
    public static function find(Commands $commands): Health
    {
        // those in the transceivers have a list of their own, which is not used here
        $environment = $commands->run('show system environment all');
        $sensors = $environment['temperature'] ?? [];
        $cooling = $environment['cooling'] ?? [];

        $temperatures = self::temperatures($sensors['tempSensors'] ?? [], '');
        foreach (['cardSlots' => 'Card', 'powerSupplySlots' => 'PowerSupply'] as $key => $type) {
            foreach ($sensors[$key] ?? [] as $slot) {
                $temperatures = [...$temperatures, ...self::temperatures($slot['tempSensors'] ?? [], $type . ($slot['relPos'] ?? '') . ' ')];
            }
        }

        $fans = [];
        foreach ([...$cooling['fanTraySlots'] ?? [], ...$cooling['powerSupplySlots'] ?? []] as $tray) {
            // as in 1 and PowerSupply1
            $name = is_numeric($tray['label'] ?? '') ? "Fan Tray $tray[label]" : $tray['label'] ?? '';
            foreach ($tray['fans'] ?? [] as $i => $fan) {
                // its speed is a percentage
                $speed = isset($fan['maxSpeed'], $fan['actualSpeed']) ? (int) round($fan['maxSpeed'] * $fan['actualSpeed'] / 100) : null;
                $fans[] = new HardwarePart("$name Fan " . $i + 1, self::status($fan['status'] ?? null), $speed);
            }
        }

        $supplies = [];
        foreach ($environment['extra'] ?? [] as $extra) {
            foreach ($extra['powerSupplies'] ?? [] as $number => $supply) {
                $supplies[] = new HardwarePart("PowerSupply$number", self::status($supply['state'] ?? null));
            }
        }

        $top = $commands->run('show processes top once');
        $idle = $top['cpuInfo']['%Cpu(s)']['idle'] ?? null;
        $version = $commands->run('show version');

        return new Health(
            $temperatures,
            $fans,
            $supplies,
            $idle === null ? [] : [new Processor('System', (int) round(100 - $idle))],
            // this counts what is in caches as free, as Linux gives it up when something needs it
            isset($version['memTotal'], $version['memFree'])
                ? [new Memory('RAM', ($version['memTotal'] - $version['memFree']) * 1024, $version['memTotal'] * 1024)]
                : [],
            [],
            self::tables($commands),
            self::disks($commands),
        );
    }

    /**
     * @param list<array<string, mixed>> $sensors
     * @return list<Temperature>
     */
    private static function temperatures(array $sensors, string $prefix): array
    {
        $temperatures = [];
        foreach ($sensors as $sensor) {
            if (isset($sensor['currentTemperature']) && ($sensor['hwStatus'] ?? 'ok') === 'ok') {
                $limit = fn (string $name) => ($sensor[$name] ?? 0) > 0 ? $sensor[$name] : null;
                $temperatures[] = new Temperature(
                    $prefix . (($sensor['description'] ?? '') ?: $sensor['name'] ?? 'Sensor'),
                    new Reading(
                        round($sensor['currentTemperature'], 2),
                        'C',
                        highWarning: $limit('overheatThreshold'),
                        highAlarm: $limit('criticalThreshold'),
                    ),
                );
            }
        }

        return $temperatures;
    }

    /**
     * @return list<HardwareTable>
     */
    private static function tables(Commands $commands): array
    {
        $tables = [];
        foreach ($commands->run('show hardware capacity')['tables'] ?? [] as $table) {
            if (($table['used'] ?? 0) + ($table['free'] ?? 0) > 0) {
                $tables[] = new HardwareTable(
                    $table['table'],
                    ($table['feature'] ?? '') ?: null,
                    ($table['chip'] ?? '') ?: null,
                    $table['used'],
                    $table['free'],
                    $table['highWatermark'] ?? null,
                );
            }
        }

        return $tables;
    }

    /**
     * @return list<Disk>
     */
    private static function disks(Commands $commands): array
    {
        $disks = [];
        foreach ($commands->runIfAllowed('show file systems')['fileSystems'] ?? [] as $system) {
            // others, such as those of other devices, do not have a size
            if (($system['size'] ?? 0) > 0 && isset($system['free'])) {
                $disks[] = new Disk(rtrim($system['prefix'] ?? '', ':'), (int) ($system['size'] - $system['free']), (int) $system['size']);
            }
        }

        return $disks;
    }

    private static function status(?string $status): ?HardwareStatus
    {
        return match ($status) {
            'ok' => HardwareStatus::Ok,
            'failed' => HardwareStatus::Failed,
            'powerLoss' => HardwareStatus::Off,
            'notInserted' => HardwareStatus::Absent,
            null, 'unknown', 'unknownHwStatus' => null,
            default => HardwareStatus::Warning,
        };
    }
}
