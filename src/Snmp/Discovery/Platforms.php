<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Network\Platform;
use Parley\Snmp\Client;
use Parley\Snmp\Exception\NoSuchRowException;
use Parley\Snmp\Mib\EntityMib\EntPhysicalEntry;

/**
 * Finds out what a device is from, in order:
 *
 * - its description, if that is still what the vendor made it. It is the most specific, but operators can change it.
 * - its object ID, which says whose it is and cannot be changed.
 * - its chassis in ENTITY-MIB, which most have.
 * - the vendor's own MIB, for some.
 *
 * To add a device, add its description to DESCRIPTIONS and to the tests. If the model there is really a series, or a code
 * name, then call it family and it is only used if there is nothing better.
 *
 * @internal
 */
final class Platforms
{
    private const string ENTERPRISES = '1.3.6.1.4.1.';

    /** Object ID, less the above => [vendor, OS if they only have one]. The first which matches is used. */
    private const array VENDORS = [
        '9.' => ['Cisco Systems', null],
        '11.' => ['Hewlett-Packard', null],
        '207.' => ['Allied Telesis', null],
        '674.' => ['Dell', null],
        '1588.' => ['Brocade', null],
        '1916.' => ['Extreme Networks', 'ExtremeXOS'],
        '1991.' => ['Brocade', 'IronWare'],
        '2011.' => ['Huawei', null],
        '2636.' => ['Juniper Networks', 'JUNOS'],
        '6027.' => ['Dell', null],
        '6486.' => ['Alcatel-Lucent', 'AOS'],
        '6527.1.20.' => ['Nokia', 'SR Linux'],
        '6527.' => ['Nokia', 'SR OS'],
        '14988.' => ['MikroTik', 'RouterOS'],
        '25506.' => ['H3C', 'Comware'],
        '30065.' => ['Arista', 'EOS'],
        '40310.' => ['Cumulus Networks', 'Cumulus Linux'],
        '47196.4.1.1.1.' => ['Hewlett-Packard', 'ArubaOS-CX'],
        '52642.' => ['FiberStore', 'FSOS'],
    ];

    /**
     * [vendor, OS, regular expression]. The first which matches is used, and all white space is a single space by then.
     *
     * The named groups are: vendor, model, family, version and date.
     */
    private const array DESCRIPTIONS = [
        ['Arista', 'EOS', '/^Arista Networks EOS version (?<version>\S+) running on an Arista Networks (?<model>\S+)/'],

        ['Juniper Networks', 'JUNOS', '/^Juniper Networks, Inc\. (?<model>\S+) .*kernel JUNOS (?<version>[^\s,]+)(?:, Build date: (?<date>\S+ \S+ \S+))?/i'],
        ['Juniper Networks', 'JUNOS', '/^Juniper Networks (?<model>\S+) .*Junos OS Release (?<version>\S+)/'],

        ['Extreme Networks', 'ExtremeXOS', '/^ExtremeXOS (?:\((?<model>[^)]+)\) )?version (?<version>\S+ \S+)(?: by \S+ on \w+ (?<date>.+))?/'],
        ['Extreme Networks', 'SLX', '/^Extreme (?<model>BR-\S+) Router, SLX Operating System Version (?<version>\S+?)\.?$/'],

        // the Catalyst 3650, 3850, etc. do not always say that they are IOS-XE. Nor do those with the name of a release.
        ['Cisco Systems', 'IOS-XE', '/^Cisco IOS Software, IOS-XE Software, (?<family>.+?) Software \(.+?\), Version (?<version>[^\s,]+)/'],
        ['Cisco Systems', 'IOS-XE', '/^Cisco IOS Software \[\w+\], (?<family>.+?) Software .*?\(.+?\), Version (?<version>[^\s,]+)(?:.*? Compiled \w+ (?<date>\S+ \S+))?/'],
        ['Cisco Systems', 'IOS-XE', '/^Cisco IOS Software, (?<family>.+?) Software \((?:CAT3K_CAA|\w*LINUX_IOSD).+?\), Version (?<version>[^\s,]+)(?:.*? Compiled \w+ (?<date>\S+ \S+))?/'],
        ['Cisco Systems', 'IOS', '/^Cisco IOS Software, (?<family>.+?) Software \(.+?\), Version (?<version>[^\s,]+)(?:.*? Compiled \w+ (?<date>\S+ \S+))?/'],
        ['Cisco Systems', 'IOS', '/^Cisco Internetwork Operating System Software IOS \(tm\) (?<family>\S+) Software \(.+?\), Version (?<version>[^\s,]+)(?:.*? Compiled \w+ (?<date>\S+ \S+))?/'],
        ['Cisco Systems', 'IOS XR', '/^Cisco IOS XR Software \((?:Cisco )?(?<family>[^)]+)\), Version (?<version>[^\s,\[]+)/'],
        ['Cisco Systems', 'NX-OS', '/^Cisco NX-OS(?:\(tm\))? (?:Nexus\d* (?<model>\S+)|(?<family>n\d\w*)|\S+), Software \(.+?\), Version (?<version>[^\s,]+)(?:.*? Compiled (?<date>\S+ \S+))?/'],

        ['Brocade', 'NOS', '/^Brocade\b.*?, (?<model>BR-[^,]+), Network Operating System Software Version (?<version>\S+?)\.?$/'],
        [null, 'IronWare', '/^(?<vendor>Brocade|Foundry Networks)(?: Communications? Systems)?(?:, Inc\.)? (?:Stacking System )?(?<model>[^,(]+?)(?: \(.+?\))?, IronWare Version (?<version>\S+)(?: Compiled on (?<date>.+?) labeled)?/'],

        // the version of VRP is little use, as what people upgrade is the release: V200R019C10SPC800
        ['Huawei', 'VRP', '/^(?<model>[A-Z]+\d\S*) Huawei Versatile Routing Platform Software.*?Version \S+ \(\S+ (?<version>V\w+)\)/i'],
        ['Huawei', 'VRP', '/^Huawei Versatile Routing Platform Software.*?Version \S+ \((?<family>\S+) (?<version>V\w+)\)(?:.*Ltd\.? (?:HUAWEI ?)?(?<model>\S+))?/i'],
        ['Huawei', null, '/^Huawei /i'],

        ['Dell', 'FTOS', '/^(?:Dell (?:EMC )?(?:Force10|Networking) OS|Force10 Networks) .*Application Software Version: (?<version>\S+) Series: (?<model>\S+)(?:.* Build Time: \w+ (?<date>.+))?/'],
        ['FiberStore', 'FSOS', '/^FSOS software, \S+ software \((?<model>[^)]+)\), Version (?<version>\S+)(?:.*? Compiled (?<date>.+))?/'],
        ['Allied Telesis', 'AW+', '/^Allied Telesis router\/switch, (?:AW\+ v|Software \(AlliedWare Plus\) Version )(?<version>[\d.-]+)/'],
        ['Alcatel-Lucent', 'AOS', '/^Alcatel-Lucent (?:(?<model>OS[^\s\/]+)\S* )?(?<version>\d\S+) \w+, (?<date>\w+ \d+, \d+)/'],
        ['Hewlett-Packard', 'ProCurve', '/^(?:HPE?|Aruba) (?<model>J\w+ [^,]+?)(?: Switch)?, revision (?<version>[A-Z]+\.[^\s,]+)/'],
        ['Hewlett-Packard', 'ProCurve', '/^ProCurve (?<model>\w+ Switch [^\s,]+).*?, revision (?<version>[^\s,]+)/'],
        ['H3C', 'Comware', '/^H3C Comware software\. H3C (?<model>\S+) Product Version (?<version>\S+?)\.? /i'],
        ['H3C', 'Comware', '/^H3C Comware Platform Software, Software Version (?<version>.+?) H3C (?<model>\S+) Copyright/'],
        ['H3C', null, '/^H3C Switch (?<model>\S+) Software Version (?<version>.+?) Copyright/'],
        ['Hitachi Cable', null, '/^Hitachi Cable Ethernet Switch (?<model>\S+) Ver\.(?<version>\S+)/'],
        ['MRV', null, '/^LX Console Manager, s\/w version=(?<version>\S+)/'],
        // the version is only there from RouterOS 7.20 or so. The other is how ENTITY-MIB has it.
        ['MikroTik', 'RouterOS', '/^RouterOS (?<version>\d\S+)(?: \(\S+\))? on (?<model>\S+)$/'],
        ['MikroTik', 'RouterOS', '/^RouterOS (?<model>\S+)(?: (?<version>\d\S+)(?: \(\S+\))?)?$/'],
        ['Quanta', 'VxWorks', '/^FASTPATH Switching/i'],
        ['IgniteNet', null, '/^(?<model>FNS-SFP-24)$/'],

        ['Cumulus Networks', 'Cumulus Linux', '/^Cumulus.Linux (?<version>[\d.]+)/i'],
        ['Cumulus Networks', 'Cumulus Linux', '/^Linux \S+ \S+\+cl\d/'],
        [null, 'Linux', '/^Linux \S+ (?<version>\S+) #\S*?(?:-(?<vendor>Ubuntu))? .*?\b(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun) (?<date>\w+ +\d+ \S+ \w+ \d{4})/'],
    ];

    /** For those which do not say what model they are. By object ID, less ENTERPRISES. */
    private const array MODELS = [
        '207.1.14.118' => 'AT-28GTX',
        '2011.2.6.6.1' => 'MA5300V1',
        '2011.2.80.8' => 'MA5600T',
        '2011.2.123' => 'MA5603T',
        '2011.2.169' => 'MA5616',
        '2011.2.220.35' => 'ATN 910C-D',
        '2011.2.223.2' => 'S7706',
        '2011.2.239.32' => 'CE6870-48S6CQ-EI',
        '2011.2.239.50' => 'CE8850-64CQ-EI',
        '2011.2.239.51' => 'CE8861EI',
        '2011.2.239.66' => 'CE6881-48S6CQ',
    ];

    /** Where vendors have these other than in ENTITY-MIB. By the same start of the object ID as in VENDORS. */
    private const array VENDOR_OBJECTS = [
        '11.' => ['serial' => '1.3.6.1.4.1.11.2.36.1.1.2.9'],
        '1991.' => ['serial' => '1.3.6.1.4.1.1991.1.1.1.1.2'],
        '2011.' => ['version' => '1.3.6.1.4.1.2011.6.3.1.3'],
        '14988.' => ['version' => '1.3.6.1.4.1.14988.1.1.4.4', 'serial' => '1.3.6.1.4.1.14988.1.1.7.3'],
        '2636.' => ['description' => '1.3.6.1.4.1.2636.3.1.2', 'serial' => '1.3.6.1.4.1.2636.3.1.3'],
    ];

    public static function find(Client $client, Hardware $hardware, string $description, string $objectId): Platform
    {
        $objectId = str_starts_with($objectId, self::ENTERPRISES) ? substr($objectId, strlen(self::ENTERPRISES)) : '';
        $said = self::fromDescription($description);
        [$vendor, $os] = self::startOf(self::VENDORS, $objectId) ?? [null, null];
        $chassis = self::chassis($client, $hardware);

        $vendor = $said['vendor'] ?? $vendor ?? Hardware::text($chassis?->mfgName);
        $model = $said['model'] ?? self::MODELS[$objectId] ?? self::model($vendor, $chassis?->descr, $chassis?->modelName);
        $version = $said['version'] ?? Hardware::text($chassis?->softwareRev);
        $serial = Hardware::text($chassis?->serialNum);

        if ($model === null || $version === null || $serial === null) {
            $objects = self::startOf(self::VENDOR_OBJECTS, $objectId) ?? [];
            $values = $objects === [] ? [] : $client->transport->get(array_map(fn (string $oid) => "$oid.0", array_values($objects)));
            $value = fn (string $name) => Hardware::text((string) ($values[($objects[$name] ?? '') . '.0']->raw ?? ''));

            $model ??= self::model($vendor, $value('description'), null);
            $version ??= $value('version');
            $serial ??= $value('serial');
        }

        return new Platform(
            $vendor,
            $vendor === 'Juniper Networks' && $model !== null ? strtoupper($model) : $model ?? $said['family'] ?? null,
            $said['os'] ?? $os,
            $version,
            self::date($said['date'] ?? null),
            $serial,
        );
    }

    /**
     * @return array<string, string|null>
     */
    private static function fromDescription(string $description): array
    {
        $description = trim(preg_replace('/\s+/', ' ', $description) ?? '');

        foreach (self::DESCRIPTIONS as [$vendor, $os, $pattern]) {
            if (preg_match($pattern, $description, $m, PREG_UNMATCHED_AS_NULL) === 1) {
                // Extreme have the version and then the build, which often starts with or is the same as the version
                if ($os === 'ExtremeXOS') {
                    [$version, $build] = explode(' ', $m['version']);
                    $m['version'] = str_starts_with($build, $version) ? $build : $m['version'];
                }

                return ['vendor' => $m['vendor'] ?? $vendor, 'os' => $os] + $m;
            }
        }

        return [];
    }

    /**
     * The first chassis, or whatever the first part is if nothing says that it is a chassis
     */
    private static function chassis(Client $client, Hardware $hardware): ?EntPhysicalEntry
    {
        $mib = $client->mibs()->entityMib();
        $first = null;
        foreach ($hardware->parts as $index => $part) {
            $first ??= $index;
            if ($part->class?->name === 'chassis') {
                $first = $index;
                break;
            }
        }

        try {
            return $first === null ? null : $mib->entPhysicalEntry($first);
        } catch (NoSuchRowException) {
            return null;
        }
    }

    private static function model(?string $vendor, ?string $description, ?string $model): ?string
    {
        $description = Hardware::text($description);

        return match ($vendor) {
            // Juniper EX4600-40F Switch, or Juniper JNP204 [MX204] Edge Router. The model is a part number.
            'Juniper Networks' => preg_match('/^.*\[\K\w+(?=\])|\b[A-Z]+\d[\w-]*/i', $description ?? '', $m) === 1 ? $m[0] : null,

            // likewise
            'Extreme Networks' => $description,

            // for when someone has changed the description of the device itself
            'MikroTik' => self::fromDescription($description ?? '')['model'] ?? null,

            // Edgecore x86_64-accton_as5812_54x-r0 5812-54X-O-AC-F Chassis
            'Cumulus Networks' => preg_match('/^(\S+) .*?(\S+) Chassis/', $description ?? '', $m) === 1 ? "$m[1] $m[2]" : null,

            default => Hardware::text($model),
        };
    }

    private static function date(?string $date): ?\DateTimeImmutable
    {
        if ($date === null) {
            return null;
        }

        try {
            return new \DateTimeImmutable(str_replace(' at ', ' ', $date))
                ->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        } catch (\DateMalformedStringException) {
            return null;
        }
    }

    /**
     * @template T
     * @param array<string, T> $values By the start of an object ID
     * @return T|null
     */
    private static function startOf(array $values, string $objectId): mixed
    {
        return array_find($values, fn (mixed $_, int|string $start) => str_starts_with($objectId, (string) $start));
    }
}
