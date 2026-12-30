<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tools;

use OpenSolutions\Snmp\Mib\Ieee8023LagMib\Dot3adAggEntry;
use OpenSolutions\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortEntry;
use OpenSolutions\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortListEntry;
use OpenSolutions\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Snmp\Mib\MauMib\IfMauAutoNegEntry;
use OpenSolutions\Snmp\Mib\MauMib\IfMauEntry;
use OpenSolutions\Snmp\Mib\SnmpFrameworkMib;
use OpenSolutions\Snmp\Mib\Snmpv2Mib;
use OpenSolutions\Snmp\Value;
use OpenSolutions\Snmp\ValueType;

/**
 * Removes anything identifiable from a recording of a device so that it can be used as a test.
 *
 * This only keeps what it knows to be safe: text and addresses which are not dealt with here are left out.
 */
final class Anonymiser
{
    /** What to record, and so all that is kept */
    public const array SUBTREES = [
        '1.3.6.1.2.1.1',            // system
        '1.3.6.1.2.1.2.2',          // interfaces
        '1.3.6.1.2.1.31.1.1',       // more on interfaces
        '1.3.6.1.2.1.31.1.2',       // interface stack
        '1.3.6.1.2.1.26',           // MAU-MIB
        '1.2.840.10006.300.43',     // IEEE8023-LAG-MIB
        '1.3.6.1.6.3.10.2.1',       // SNMP engine
        '1.3.6.1.4.1.9.9.98.1.1.1', // CISCO-PAGP-MIB
    ];

    private const string NAME = 'device01';

    /** @var array<string, string> Fake MAC addresses by real one, so that those which were the same still are */
    private array $macs = [];

    /** @var array<string, true> Text for a person to check */
    public private(set) array $text = [];

    /**
     * @param array<string, Value> $values
     * @return array<string, Value>
     */
    public function anonymise(array $values): array
    {
        $names = $this->names($values);
        $replace = [
            self::instance(Snmpv2Mib::OBJECTS['sysName']) => self::NAME,
            self::instance(Snmpv2Mib::OBJECTS['sysContact']) => 'noc@example.com',
            self::instance(Snmpv2Mib::OBJECTS['sysLocation']) => 'Location',
            self::instance(SnmpFrameworkMib::OBJECTS['snmpEngineID']) => "\x80\x00\x00\x00\x04" . self::NAME,
        ];

        $safe = [];
        foreach ($values as $oid => $value) {
            if (!self::isIn($oid, self::SUBTREES)) {
                continue;
            }

            $text = $value->type === ValueType::OctetString ? (string) $value->raw : null;

            $new = match (true) {
                $value->type === ValueType::IpAddress => null,
                self::isIn($oid, self::trafficColumns()) => 0,
                $text === null, $text === '' => $value->raw,
                isset($replace[$oid]) => $replace[$oid],
                self::isIn($oid, [IfEntry::COLUMNS['alias']]) => 'Description of ' . substr($oid, strlen(IfEntry::COLUMNS['alias']) + 1),
                self::isIn($oid, self::macColumns()) => $this->mac($text),
                self::isIn($oid, self::binaryColumns()) => $text,
                self::isIn($oid, self::textColumns()) => $this->text($text, $names),
                default => null,
            };

            if ($new !== null) {
                $safe[$oid] = new Value($value->type, $new);
            }
        }

        return $safe;
    }

    /**
     * In the format which ReplayTransport reads
     *
     * @param array<string, Value> $values
     */
    public static function format(array $values): string
    {
        $lines = '';
        foreach ($values as $oid => $value) {
            $lines .= ".$oid = " . match ($value->type) {
                ValueType::Integer => "INTEGER: $value->raw",
                ValueType::Unsigned => "Gauge32: $value->raw",
                ValueType::Counter64 => "Counter64: $value->raw",
                ValueType::TimeTicks => "Timeticks: ($value->raw)",
                ValueType::ObjectIdentifier => "OID: .$value->raw",
                ValueType::IpAddress => "IpAddress: $value->raw",
                ValueType::Float => "Opaque: Float: $value->raw",
                ValueType::OctetString => self::formatString((string) $value->raw),
            } . "\n";
        }

        return $lines;
    }

    private static function formatString(string $value): string
    {
        return match (true) {
            $value === '' => '""',
            preg_match('/^[\x20-\x7E]+$/', $value) === 1 => 'STRING: "' . addcslashes($value, '"\\') . '"',
            default => 'Hex-STRING: ' . strtoupper(implode(' ', str_split(bin2hex($value), 2))),
        };
    }

    /**
     * What the device calls itself, with and without its domain, as this can be in other text
     *
     * @param array<string, Value> $values
     * @return list<string>
     */
    private function names(array $values): array
    {
        $name = (string) ($values[self::instance(Snmpv2Mib::OBJECTS['sysName'])]->raw ?? '');

        return array_values(array_filter([$name, explode('.', $name)[0]], fn (string $n) => $n !== ''));
    }

    private function text(string $text, array $names): string
    {
        $text = str_ireplace($names, self::NAME, $text);
        // things which can be in sysDescr
        $text = preg_replace('/\b\d{1,3}(\.\d{1,3}){3}\b(?!\.)/', '192.0.2.1', $text);
        $text = preg_replace('/\b([0-9a-f]{2}[:-]){5}[0-9a-f]{2}\b/i', '02:00:00:00:00:00', $text);
        $text = preg_replace('/\b(s\/?n|serial( (number|no\.?))?)[ :#=]+\S+/i', '$1 X', $text);
        $this->text[$text] = true;

        return $text;
    }

    private function mac(string $mac): ?string
    {
        if (strlen($mac) !== 6) {
            return null;
        }

        // all zeros is no address rather than an address
        return trim($mac, "\0") === '' ? $mac : $this->macs[$mac] ??= "\x02\x00\x00" . substr(pack('N', count($this->macs) + 1), 1);
    }

    private static function instance(string $oid): string
    {
        return "$oid.0";
    }

    /**
     * @param list<string> $subtrees
     */
    private static function isIn(string $oid, array $subtrees): bool
    {
        return array_any($subtrees, fn (string $subtree) => str_starts_with($oid, "$subtree."));
    }

    /** @return list<string> */
    private static function trafficColumns(): array
    {
        return array_values(array_filter(
            IfEntry::COLUMNS,
            fn (string $name) => preg_match('/^(in|out|hcIn|hcOut)[A-Z]/', $name) === 1,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /** @return list<string> */
    private static function macColumns(): array
    {
        return [
            IfEntry::COLUMNS['physAddress'],
            Dot3adAggEntry::COLUMNS['macAddress'],
            Dot3adAggEntry::COLUMNS['actorSystemID'],
            Dot3adAggEntry::COLUMNS['partnerSystemID'],
            Dot3adAggPortEntry::COLUMNS['actorSystemID'],
            Dot3adAggPortEntry::COLUMNS['partnerAdminSystemID'],
            Dot3adAggPortEntry::COLUMNS['partnerOperSystemID'],
        ];
    }

    /** @return list<string> */
    private static function binaryColumns(): array
    {
        return [
            Dot3adAggPortListEntry::COLUMNS['ports'],
            Dot3adAggPortEntry::COLUMNS['actorAdminState'],
            Dot3adAggPortEntry::COLUMNS['actorOperState'],
            Dot3adAggPortEntry::COLUMNS['partnerAdminState'],
            Dot3adAggPortEntry::COLUMNS['partnerOperState'],
            IfMauEntry::COLUMNS['typeListBits'],
            IfMauAutoNegEntry::COLUMNS['capabilityBits'],
            IfMauAutoNegEntry::COLUMNS['capAdvertisedBits'],
            IfMauAutoNegEntry::COLUMNS['capReceivedBits'],
        ];
    }

    /** @return list<string> */
    private static function textColumns(): array
    {
        return [Snmpv2Mib::OBJECTS['sysDescr'], IfEntry::COLUMNS['descr'], IfEntry::COLUMNS['name']];
    }
}
