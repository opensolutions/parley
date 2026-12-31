<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Discovery;

use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Parley\Snmp\Mib\Row;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;

/**
 * What a made up device returns
 */
final class Values
{
    public const string ARISTA = '30065.1.1';
    public const string CISCO = '9.1.1';
    public const string EXTREME = '1916.2.1';
    public const string FOUNDRY = '1991.1.3.1';
    public const string HUAWEI = '2011.2.1';
    public const string JUNIPER = '2636.1.1.1.2.1';
    public const string NOKIA = '6527.1.3.1';
    public const string OTHER = '99999.1';

    /**
     * @param string $objectId Of its vendor
     * @param array<int, string> $interfaces Names by ifIndex
     * @param array<string, Value> ...$values
     * @return array<string, Value>
     */
    public static function device(string $objectId, array $interfaces = [], array ...$values): array
    {
        return array_merge(
            [
                '1.3.6.1.2.1.1.2.0' => new Value(ValueType::ObjectIdentifier, "1.3.6.1.4.1.$objectId"),
                '1.3.6.1.2.1.1.1.0' => new Value(ValueType::OctetString, $objectId === self::CISCO ? 'Cisco IOS Software, C3560E Software (C3560E-UNIVERSALK9-M), Version 15.2(4)E10' : 'A device'),
            ],
            self::table(IfEntry::class, array_map(fn (string $name) => ['type' => 6, 'name' => $name, 'connectorPresent' => 1], $interfaces)),
            ...$values,
        );
    }

    /**
     * @param class-string<Row> $row
     * @param array<int|string, array<string, int|string|Value>> $rows Values by column, by index
     * @return array<string, Value>
     */
    public static function table(string $row, array $rows): array
    {
        $values = [];
        foreach ($rows as $index => $columns) {
            foreach ($columns as $column => $value) {
                $values[$row::COLUMNS[$column] . ".$index"] = self::value($value);
            }
        }

        return $values;
    }

    /**
     * @param array<string, string> $oids The OIDs, by name
     * @param array<string, int|string|Value> $objects Values by name
     * @return array<string, Value>
     */
    public static function objects(array $oids, array $objects): array
    {
        $values = [];
        foreach ($objects as $name => $value) {
            $values["$oids[$name].0"] = self::value($value);
        }

        return $values;
    }

    /** @param array<string, Value> $values */
    public static function open(array $values): Device
    {
        return new Client(new ReplayTransport($values))->device();
    }

    /** With a bit for each */
    public static function bits(int $length, int $first, int ...$set): string
    {
        $bytes = str_repeat("\0", $length);
        foreach ($set as $number) {
            $bit = $number - $first;
            $bytes[intdiv($bit, 8)] = chr(ord($bytes[intdiv($bit, 8)]) | 0x80 >> $bit % 8);
        }

        return $bytes;
    }

    private static function value(int|string|Value $value): Value
    {
        return match (true) {
            is_int($value) => new Value(ValueType::Integer, $value),
            is_string($value) => new Value(ValueType::OctetString, $value),
            default => $value,
        };
    }
}
