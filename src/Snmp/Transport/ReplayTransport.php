<?php

declare(strict_types=1);

namespace Parley\Snmp\Transport;

use Parley\Snmp\Exception\SnmpException;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;

/**
 * Replays the recorded output of:
 *
 *     snmpwalk -v2c -c <community> -m '' -Onx <host> .1.3.6.1
 *
 * -m '' stops net-snmp from interpreting values with its own MIBs. -Ox records strings in hex so nothing is lost.
 */
final class ReplayTransport implements VlanTransport
{
    /** @var list<string> The queries made, for debugging */
    public private(set) array $queries = [];

    /**
     * @param array<string, Value> $values
     * @param array<int, array<string, Value>> $vlans What the device has for each VLAN, if it is a Cisco
     */
    public function __construct(private readonly array $values, private readonly array $vlans = [])
    {
    }

    /**
     * What a Cisco has for each VLAN is in files beside this one. For VLAN 10 of cisco.txt, that is cisco@10.txt.
     */
    public static function fromFile(string $file): self
    {
        $values = self::read($file);

        $vlans = [];
        ['dirname' => $directory, 'filename' => $name] = pathinfo($file);
        foreach (scandir($directory) ?: [] as $other) {
            if (preg_match('/^' . preg_quote($name, '/') . '@(\d+)\.txt$/', $other, $m) === 1) {
                $vlans[(int) $m[1]] = self::read("$directory/$other");
            }
        }

        return new self($values, $vlans);
    }

    /**
     * @return array<string, Value>
     */
    private static function read(string $file): array
    {
        $contents = is_file($file) ? file_get_contents($file) : false;

        if ($contents === false) {
            throw new SnmpException("Could not read $file");
        }

        // a value can span a number of lines
        preg_match_all('/^\.([\d.]+) = (.*?)(?=^\.[\d.]+ = |\z)/ms', $contents, $matches, PREG_SET_ORDER);

        $values = [];
        foreach ($matches as [, $oid, $text]) {
            $value = self::parse(rtrim($text, "\r\n"));
            if ($value !== null) {
                $values[$oid] = $value;
            }
        }

        return $values;
    }

    public function get(array $oids): array
    {
        $this->queries[] = 'get ' . count($oids) . ' OIDs';

        return array_intersect_key($this->values, array_flip($oids));
    }

    public function walk(string $oid): array
    {
        $this->queries[] = "walk $oid";

        return array_filter($this->values, fn (string $o) => str_starts_with($o, "$oid."), ARRAY_FILTER_USE_KEY);
    }

    public function set(array $values): void
    {
        throw new SnmpException('A recording cannot be changed');
    }

    public function forVlan(int $vlan): self
    {
        $this->queries[] = "vlan $vlan";

        return new self($this->vlans[$vlan] ?? []);
    }

    /** Some also have text after the bytes, which is not part of the value */
    private static function hex(string $value): string
    {
        preg_match('/^(?:[0-9A-F]{2}(?:\s+|$))*/i', $value, $m);

        return (string) hex2bin((string) preg_replace('/\s+/', '', $m[0] ?? ''));
    }

    private static function parse(string $text): ?Value
    {
        if ($text === '""') {
            return new Value(ValueType::OctetString, '');
        }

        if ($text === 'NULL' || str_starts_with($text, 'No Such ') || str_starts_with($text, 'No more variables')) {
            return null;
        }

        [$type, $value] = explode(': ', $text, 2) + [1 => ''];

        return match ($type) {
            'INTEGER' => Value::integer(ValueType::Integer, $value),
            'Counter32', 'Gauge32' => Value::integer(ValueType::Unsigned, $value),
            'Counter64' => Value::integer(ValueType::Counter64, $value),
            'Timeticks' => new Value(ValueType::TimeTicks, (int) trim($value, '(')),
            'Hex-STRING' => new Value(ValueType::OctetString, self::hex($value)),
            'STRING' => new Value(ValueType::OctetString, stripslashes(substr($value, 1, -1))),
            'OID' => new Value(ValueType::ObjectIdentifier, ltrim($value, '.')),
            'IpAddress' => new Value(ValueType::IpAddress, $value),
            'Opaque' => self::parse($value),
            'Float', 'Double' => new Value(ValueType::Float, (float) $value),
            default => throw new SnmpException("Unsupported value in recording: $text"),
        };
    }
}
