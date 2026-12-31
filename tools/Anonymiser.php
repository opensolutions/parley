<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tools;

use OpenSolutions\Snmp\Mib\Ieee8023LagMib\Dot3adAggEntry;
use OpenSolutions\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortEntry;
use OpenSolutions\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortListEntry;
use OpenSolutions\Snmp\Mib\IfMib\IfEntry;
use OpenSolutions\Snmp\Mib\JuniperDomMib\JnxDomCurrentEntry;
use OpenSolutions\Snmp\Mib\JuniperDomMib\JnxDomCurrentLaneEntry;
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
        '1.3.6.1.4.1.1916.1.4.3',   // EXTREME-PORT-MIB's LAGs
        '1.3.6.1.4.1.1916.1.4.13.1', // EXTREME-PORT-MIB's transceivers
        '1.3.6.1.2.1.47.1.1.1',     // ENTITY-MIB: the hardware, which includes transceivers and their sensors
        '1.3.6.1.2.1.47.1.3.2',     // ENTITY-MIB: which hardware is which interface
        '1.3.6.1.2.1.99.1.1',       // ENTITY-SENSOR-MIB
        '1.3.6.1.4.1.30065.3.12',   // ARISTA-ENTITY-SENSOR-MIB
        '1.3.6.1.4.1.9.9.91.1',     // CISCO-ENTITY-SENSOR-MIB
        '1.3.6.1.4.1.2636.3.1',     // JUNIPER-MIB: the hardware
        '1.3.6.1.4.1.2636.3.60.1',  // JUNIPER-DOM-MIB
    ];

    /** Text about the hardware, which is the vendor's. Serial numbers, asset tags, etc. are in other columns. */
    private const array HARDWARE_TEXT = [
        '1.3.6.1.2.1.47.1.1.1.1.2',      // entPhysicalDescr
        '1.3.6.1.2.1.47.1.1.1.1.7',      // entPhysicalName
        '1.3.6.1.2.1.47.1.1.1.1.8',      // entPhysicalHardwareRev
        '1.3.6.1.2.1.47.1.1.1.1.10',     // entPhysicalSoftwareRev
        '1.3.6.1.2.1.47.1.1.1.1.12',     // entPhysicalMfgName
        '1.3.6.1.2.1.47.1.1.1.1.13',     // entPhysicalModelName
        '1.3.6.1.2.1.99.1.1.1.6',        // entPhySensorUnitsDisplay
        '1.3.6.1.4.1.2636.3.1.2',        // jnxBoxDescr
        '1.3.6.1.4.1.2636.3.1.8.1.6',    // jnxContentsDescr
        '1.3.6.1.4.1.1916.1.4.13.1.1.1', // extremePortMauType
        '1.3.6.1.4.1.1916.1.4.13.1.1.2', // extremePortMauVendorName
    ];

    private const string NAME = 'device01';

    /** Something with at least one letter. For example: Port-Channel1, X670G2-48x-4q */
    private const string WORD = '/[\w\x80-\xFF-]*[a-z\x80-\xFF][\w\x80-\xFF-]*/i';

    /**
     * What interfaces are called when it is the vendor, rather than a person, who names them. In lower case, and without
     * numbers or punctuation. Any other word in the name of an interface could be that of a VLAN, a customer, etc.
     */
    private const array INTERFACE_WORDS = [
        'ae', 'aggregate', 'aux', 'bme', 'bond', 'br', 'bridge', 'bundle', 'bundleether', 'bvi', 'cbp', 'channel', 'console',
        'cpu', 'default', 'demux', 'docker', 'dsc', 'dummy', 'em', 'esi', 'et', 'eth', 'ether', 'ethernet', 'fa', 'fastethernet', 'fibre',
        'fortygige', 'fortygigabitethernet', 'fti', 'fourhundredgige', 'fxp', 'ge', 'gi', 'gige', 'gigabit', 'gigabitethernet', 'gr',
        'gre', 'hu', 'hundredgige', 'hundredgigabitethernet', 'in', 'inband', 'inloopback', 'interface', 'internal', 'ip',
        'ipip', 'irb', 'jsrv', 'lag', 'lc', 'level', 'lo', 'loopback', 'lsi', 'lt', 'management', 'me', 'meth', 'mgmt',
        'mgmteth', 'mif', 'mt', 'mtun', 'null', 'nu', 'nve', 'oob', 'out', 'pd', 'pe', 'peer', 'pfe', 'pfh', 'pimd', 'pime', 'pip', 'po',
        'port', 'portchannel', 'pp', 'ppp', 'rbeb', 'reth', 'rp', 'rsp', 'rtif', 'sit', 'slot', 'st', 'stack', 'stackport',
        'stacksubport', 'svi', 'swp', 'system', 'tap', 'te', 'tengige', 'tengigabitethernet', 'tengigabitethernetxge',
        'trk', 'trunk', 'tu', 'tun', 'tunnel', 'tunl', 'twe', 'twentyfivegige', 'twentyfivegigabitethernet',
        'twohundredgige', 'ud', 'unit', 'unrouted', 'ut', 'veth', 'virtual', 'virtualrouter', 'vl', 'vlan', 'vlanif', 'vme', 'vt', 'vtep',
        'vxlan', 'xe', 'xge', 'xgigabitethernet',
    ];

    /** @var array<string, string> Fake MAC addresses by real one, so that those which were the same still are */
    private array $macs = [];

    /** @var array<string, string> Fake words by real one */
    private array $words = [];

    /** @var array<string, true> Text for a person to check */
    public private(set) array $text = [];

    /** @var list<string> The words in the names of interfaces which were replaced */
    public array $replaced {
        get => array_map(strval(...), array_keys($this->words));
    }

    /**
     * @param array<string, Value> $values
     * @return array<string, Value>
     */
    public function anonymise(array $values): array
    {
        $names = $this->names($values);
        $description = self::instance(Snmpv2Mib::OBJECTS['sysDescr']);
        // the names of interfaces can include the model
        $known = self::words((string) ($values[$description]->raw ?? ''));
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
                $oid === $description, self::isIn($oid, self::HARDWARE_TEXT) => $this->text($text, $names),
                self::isIn($oid, [IfEntry::COLUMNS['descr'], IfEntry::COLUMNS['name']]) => $this->text(
                    $this->interfaceName($text, $known),
                    $names,
                ),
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
        preg_match_all('/\bversion:? v?(\d+(?:\.\d+){3})\b/i', $text, $versions); // which can look like an IP address
        $text = preg_replace_callback(
            '/\b\d{1,3}(\.\d{1,3}){3}\b(?!\.)/',
            fn (array $m) => in_array($m[0], $versions[1], true) ? $m[0] : '192.0.2.1',
            $text,
        );
        $text = preg_replace('/\b([0-9a-f]{2}[:-]){5}[0-9a-f]{2}\b/i', '02:00:00:00:00:00', $text);
        $text = preg_replace('/\b(s\/?n|serial( (number|no\.?))?)[ :#=]+\S+/i', '$1 X', $text);
        $this->text[$text] = true;

        return $text;
    }

    /**
     * @param list<string> $known Words which are safe
     */
    private function interfaceName(string $name, array $known): string
    {
        return preg_replace_callback(self::WORD, function (array $m) use ($known): string {
            $word = strtolower(preg_replace('/[\d_-]/', '', $m[0]));

            return in_array($word, self::INTERFACE_WORDS, true) || in_array($m[0], $known, true)
                ? $m[0]
                : $this->words[$m[0]] ??= 'name' . count($this->words) + 1;
        }, $name);
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        preg_match_all(self::WORD, $text, $matches);

        return $matches[0];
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
            JnxDomCurrentEntry::COLUMNS['currentAlarms'],
            JnxDomCurrentEntry::COLUMNS['lastAlarms'],
            JnxDomCurrentEntry::COLUMNS['currentWarnings'],
            JnxDomCurrentLaneEntry::COLUMNS['currentLaneAlarms'],
            JnxDomCurrentLaneEntry::COLUMNS['laneLastAlarms'],
            JnxDomCurrentLaneEntry::COLUMNS['currentLaneWarnings'],
        ];
    }
}
