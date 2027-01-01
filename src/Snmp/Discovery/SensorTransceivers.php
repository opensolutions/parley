<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Lane;
use Parley\Network\Reading;
use Parley\Network\Transceiver;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\EntitySensorMib\EntPhySensorEntry;
use Parley\Snmp\Mib\Table;

/**
 * Most vendors have the readings as general purpose sensors: ENTITY-SENSOR-MIB or CISCO-ENTITY-SENSOR-MIB has the values of
 * those parts in ENTITY-MIB which are sensors.
 *
 * There is nothing standard to say what a sensor is measuring except for its name. For example:
 *
 *     Arista:       DOM RX Power Sensor for Ethernet49/2
 *     Cisco IOS:    Te1/1 Receive Power Sensor
 *     Cisco NX-OS:  Ethernet1/49 Lane 2 Transceiver Receive Power Sensor
 *     Extreme:      SFP RX Power Channel 2 Sensor
 *
 * @internal
 */
final class SensorTransceivers
{
    private const string CISCO = '1.3.6.1.4.1.9.';
    private const string EXTREME = '1.3.6.1.4.1.1916.';

    /** What a sensor measures by what is in its name */
    private const array KINDS = [
        'rxPower' => '/\b(rx|receiver?)\b.*\bpower\b/i',
        'txPower' => '/\b(tx|transmit(ter)?)\b.*\bpower\b/i',
        'bias' => '/\b(bias|current)\b/i',
        'temperature' => '/\b(temperature|temp)\b/i',
        'voltage' => '/\b(voltage|volt)\b/i',
    ];

    /**
     * @param array<int, \Closure(string): ?Reading> $values See values()
     * @return array<int, Transceiver> By ifIndex
     */
    public static function find(array $values, Hardware $hardware): array
    {
        $found = $sensors = [];
        foreach ($values as $index => $read) {
            $part = $hardware->parts->row($index);
            $kind = array_find_key(self::KINDS, fn (string $regex) => preg_match($regex, Hardware::describe($part)) === 1);
            $reading = $kind === null ? null : $read($kind);

            if ($reading !== null) {
                foreach ($hardware->where($part) as [$ifIndex, $lane]) {
                    $found[$ifIndex][$kind][$lane] ??= $reading;
                    $sensors[$ifIndex] ??= $part;
                }
            }
        }

        $transceivers = [];
        foreach ($found as $ifIndex => $readings) {
            // other hardware can have a temperature, etc. but only transceivers have light levels
            $numbers = array_keys(($readings['rxPower'] ?? []) + ($readings['txPower'] ?? []) + ($readings['bias'] ?? []));
            if ($numbers === []) {
                continue;
            }
            sort($numbers);

            // Extreme do not list transceivers but some of their sensors have the details
            $module = $hardware->modules()[$ifIndex] ?? $sensors[$ifIndex];
            $transceivers[$ifIndex] = new Transceiver(
                $readings['temperature'][1] ?? null,
                $readings['voltage'][1] ?? null,
                array_map(fn (int $number) => new Lane(
                    $number,
                    $readings['rxPower'][$number] ?? null,
                    $readings['txPower'][$number] ?? null,
                    $readings['bias'][$number] ?? null,
                ), $numbers),
                Hardware::text($module->mfgName),
                Hardware::text($module->modelName),
                Hardware::text($module->serialNum),
            );
        }

        return $transceivers;
    }

    /** What IOS XR has for a transceiver that does not measure something, such as -3276.8 C */
    private const int NO_READING = -32768;

    /**
     * @param Table<EntPhySensorEntry> $sensors
     * @return array<int, \Closure(string): ?Reading> By entPhysicalIndex. These get the reading, given what it is of.
     */
    public static function values(Client $client, string $objectId, Table $sensors): array
    {
        $values = [];
        $limits = $client->mibs()->aristaEntitySensorMib()->aristaEntSensorThresholdTable();
        foreach ($sensors as $index => $sensor) {
            $values[$index] = fn (string $kind) => str_starts_with($objectId, self::EXTREME)
                ? self::extreme($kind, $sensor->operStatus?->name, $sensor->value)
                : self::reading($kind, $sensor->type?->name, $sensor->scale?->value, $sensor->precision, [
                    in_array($sensor->operStatus?->name, ['ok', null], true) ? $sensor->value : null,
                    $limits->row($index)->thresholdLowCritical,
                    $limits->row($index)->thresholdLowWarning,
                    $limits->row($index)->thresholdHighWarning,
                    $limits->row($index)->thresholdHighCritical,
                ]);
        }

        if ($values !== [] || !str_starts_with($objectId, self::CISCO)) {
            return $values;
        }

        $thresholds = [];
        foreach ($client->mibs()->ciscoEntitySensorMib()->entSensorThresholdTable() as $threshold) {
            $side = str_starts_with($threshold->relation?->name ?? '', 'less') ? 'low' : 'high';
            $thresholds[$threshold->entPhysicalIndex][$side][] = $threshold->value;
        }

        foreach ($client->mibs()->ciscoEntitySensorMib()->entSensorValueTable() as $index => $sensor) {
            // the furthest from normal is the alarm
            $low = $thresholds[$index]['low'] ?? [];
            $high = $thresholds[$index]['high'] ?? [];
            sort($low);
            rsort($high);

            $values[$index] = fn (string $kind) => self::reading($kind, $sensor->type?->name, $sensor->scale?->value, $sensor->precision, [
                in_array($sensor->status?->name, ['ok', null], true) ? $sensor->value : null,
                $low[0] ?? null,
                $low[1] ?? null,
                $high[1] ?? null,
                $high[0] ?? null,
            ]);
        }

        return $values;
    }

    /**
     * Extreme say that all power is in microwatts, but light received is really in dBm and light sent is in tenths of a
     * microwatt. We have checked this against 'show ports 3 transceiver information detail'.
     *
     * All but the light sent are missing their decimal places: -6.26 dBm is -6, and 28.51 C is 28. There are no limits, even
     * though the CLI has them.
     */
    private static function extreme(string $kind, ?string $status, ?int $value): ?Reading
    {
        // 40G transceivers are 'unavailable' but still have readings
        if ($value === null || $status === 'nonoperational' || ($status === 'unavailable' && $value === 0)) {
            return null;
        }

        return match ($kind) {
            'rxPower' => new Reading(max(Reading::NO_LIGHT, (float) $value), 'dBm'), // which can be -9999
            'txPower' => new Reading(Reading::dbm($value / 10_000), 'dBm'),
            'bias' => new Reading($value, 'mA'),
            'temperature' => new Reading($value, 'C'),
            'voltage' => new Reading($value, 'V'),
        };
    }

    /**
     * @param array{?int, ?int, ?int, ?int, ?int} $numbers The value, low alarm, low warning, high warning and high alarm
     */
    private static function reading(string $kind, ?string $type, ?int $scale, ?int $precision, array $numbers): ?Reading
    {
        $numbers = array_map(fn (?int $n) => $n === self::NO_READING ? null : $n, $numbers);
        if ($numbers[0] === null || $scale === null) {
            return null;
        }

        // scales are 9 for units, 8 for milli, 10 for kilo, etc.
        $factor = 10 ** (3 * ($scale - 9) - ($precision ?? 0));
        $power = in_array($kind, ['rxPower', 'txPower'], true);

        [$unit, $convert] = match (true) {
            $power && $type === 'watts' => ['dBm', fn (float $v) => Reading::dbm($v * 1000)],
            $power && $type === 'dBm' => ['dBm', fn (float $v) => $v],
            $kind === 'bias' && $type === 'amperes' => ['mA', fn (float $v) => $v * 1000],
            $kind === 'temperature' && $type === 'celsius' => ['C', fn (float $v) => $v],
            $kind === 'voltage' && in_array($type, ['voltsDC', 'voltsAC'], true) => ['V', fn (float $v) => $v],
            default => [null, null],
        };
        if ($unit === null) {
            return null;
        }

        return new Reading(...array_map(fn (?int $n) => $n === null ? null : round($convert($n * $factor), 4), [
            'value' => $numbers[0],
            'lowAlarm' => $numbers[1],
            'lowWarning' => $numbers[2],
            'highWarning' => $numbers[3],
            'highAlarm' => $numbers[4],
        ]), unit: $unit);
    }
}
