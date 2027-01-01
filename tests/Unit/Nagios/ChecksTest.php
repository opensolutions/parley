<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Nagios;

use Parley\Eapi\Client as EapiClient;
use Parley\Exception\AuthenticationException;
use Parley\Exception\TimeoutException;
use Parley\Nagios\Application;
use Parley\Nagios\Result;
use Parley\Nagios\Status;
use Parley\Network\Device;
use Parley\Snmp\Client;
use Parley\Snmp\Mib\AristaBgp4v2Mib\AristaBgp4V2PeerEntry;
use Parley\Snmp\Mib\AristaBgp4v2Mib\AristaBgp4V2PrefixGaugesEntry;
use Parley\Snmp\Mib\AristaIfMib\AristaIfEntry;
use Parley\Snmp\Mib\CiscoConfigManMib;
use Parley\Snmp\Mib\EtherLikeMib\Dot3StatsEntry;
use Parley\Snmp\Mib\Ieee8023LagMib\Dot3adAggEntry;
use Parley\Snmp\Mib\Ieee8023LagMib\Dot3adAggPortEntry;
use Parley\Snmp\Mib\IfMib\IfEntry;
use Parley\Snmp\Mib\JuniperVirtualchassisMib\JnxVirtualChassisMemberEntry;
use Parley\Snmp\Mib\MikrotikMib\MtxrGaugeTableEntry;
use Parley\Snmp\Mib\MikrotikMib\MtxrOpticalTableEntry;
use Parley\Snmp\Mib\Snmpv2Mib;
use Parley\Snmp\Value;
use Parley\Snmp\ValueType;
use Parley\Tests\Unit\Eapi\FakeTransport;
use Parley\Tests\Unit\Snmp\Discovery\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Each check, from its arguments to what Nagios is given
 */
final class ChecksTest extends TestCase
{
    private const string DEVICES = __DIR__ . '/../../fixtures/devices';

    /** 192.0.2.N */
    private const string PEER = '1.1.4.192.0.2.';

    private string $state;

    protected function setUp(): void
    {
        $this->state = sys_get_temp_dir() . '/parley-test-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("$this->state/*") ?: []);
        is_dir($this->state) && rmdir($this->state);
    }

    /**
     * What each says for real devices. Empty is that it cannot tell.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function recordings(): iterable
    {
        $expected = [
            'arista-7280cr3a' => [
                'hardware' => 'OK: 8 fans, 2 power supplies, 42 temperatures',
                'cpu' => 'OK: CPU is at 1.9%, over 17 cores',
                // without what is only cached, as with eAPI
                'memory' => 'OK: RAM 8.3%',
                'disk' => 'OK: Flash 1.2%, Tmp 0%, Root 1.2%, Log 2.7%, Core 0%',
                'optics' => 'OK: 21 transceivers',
                'lags' => 'OK: 8 LAGs',
                'tables' => 'OK: 113 tables, and the fullest is EEDB Resource1 Fap0 at 33.3%',
                'problems' => 'OK: No problems found',
                'bgp' => '',
                'config' => '',
            ],
            'cisco' => [
                'hardware' => 'OK: 2 fans, 2 power supplies, 1 temperature',
                'cpu' => 'OK: WS-C3560X-24 21%',
                'memory' => 'OK: Processor 24.8%, I/O 33.5%, Driver text 0%',
                'disk' => '',
                // which SNMP's own counter says is 386 days
                'uptime' => 'OK: Up for 1380 days 19 hours',
            ],
            'extreme' => [
                'hardware' => 'OK: 6 fans, 2 power supplies, 1 temperature',
                'uptime' => 'OK: Up for 3020 days 19 hours',
                'optics' => 'OK: 16 transceivers',
            ],
            'juniper-ex4600' => [
                'hardware' => 'WARNING: The device has a minor alarm for ',
                'disk' => 'WARNING: The disk / is 90.3% full',
                'optics' => 'WARNING: xe-0/0/23 (Description of 559): light received is -0.59 dBm, and should be under -1',
                'config' => 'OK: The config is saved, and last changed ',
                'stack' => '',
                'mlag' => '',
                'routing' => '',
            ],
            'mikrotik-rb5009upr' => [
                'hardware' => 'OK: 1 temperature',
                'cpu' => 'OK: CPU is at 1%, over 4 cores',
                'memory' => 'OK: main memory 16.2%',
                'lags' => '',
                'optics' => '',
            ],
        ];
        foreach ($expected as $device => $checks) {
            foreach ($checks as $check => $output) {
                yield "$check on $device" => [$device, $check, $output];
            }
        }
    }

    #[DataProvider('recordings')]
    public function testRecordings(string $device, string $check, string $expected): void
    {
        $result = $this->check(Client::replay(self::DEVICES . "/$device.txt")->device(), $check, '--no-perfdata');

        self::assertStringStartsWith($expected === '' ? 'UNKNOWN: ' : $expected, $result->output);
        self::assertSame(explode(':', $result->output)[0], $result->status->label());
    }

    public function testEapiGivesTheSame(): void
    {
        foreach (['hardware', 'memory', 'optics', 'lags', 'ports', 'tables', 'problems'] as $check) {
            $snmp = $this->check(Client::replay(self::DEVICES . '/arista-7280cr3a.txt')->device(), $check, '--no-perfdata');
            $eapi = $this->check(EapiClient::replay(__DIR__ . '/../../fixtures/eapi/arista-7280cr3a')->device(), $check, '--no-perfdata');

            self::assertSame($snmp->output, $eapi->output);
        }
    }

    public function testHardware(): void
    {
        $gauge = fn (string $name, int $value, int $unit) => ['name' => $name, 'value' => $value, 'unit' => $unit];
        $device = fn () => Values::open(Values::device(Values::MIKROTIK, [], Values::table(MtxrGaugeTableEntry::class, [
            1 => $gauge('cpu-temperature', 61, 1), 2 => $gauge('fan1-speed', 3825, 2), 3 => $gauge('fan-state', 0, 6), 4 => $gauge('psu1-state', 0, 6), 5 => $gauge('psu2-state', 1, 6),
        ])));

        self::assertSame(
            "CRITICAL: psu2: failed | 'fan1'=3825 'cpu-temperature'=61;65;70",
            $this->check($device(), 'hardware', '--warning=65', '--critical=70')->output,
        );
        self::assertSame("CRITICAL: cpu-temperature is at 61 C | 'cpu-temperature'=61;50;60", $this->check($device(), 'hardware', '-w50', '-c60', '--skip=fans,power')->output);
        self::assertSame('OK: 1 fan, 1 power supply, 1 temperature', $this->check($device(), 'hardware', '--ignore=psu2', '--no-perfdata')->output);
        self::assertSame(
            'CRITICAL: There should be at least 2 working power supplies, and there is 1',
            $this->check($device(), 'hardware', '--ignore=psu2', '--expect=power:2,fans:1', '--no-perfdata')->output,
        );
        self::assertSame('WARNING: psu2: failed', $this->check($device(), 'hardware', '--no-critical', '--no-perfdata')->output);
    }

    public function testCpuOfEachCore(): void
    {
        $device = fn () => Client::replay(self::DEVICES . '/mikrotik-rb5009upr.txt')->device();

        self::assertSame(Status::Ok, $this->check($device(), 'cpu')->status);
        self::assertStringStartsWith('WARNING: CPU Processor 1 is at 1%; CPU Processor 2 is at 1%', $this->check($device(), 'cpu', '--each', '--warning=0')->output);
    }

    public function testUptime(): void
    {
        $device = fn (int $seconds) => Values::open(Values::device(Values::OTHER, [], Values::objects(Snmpv2Mib::OBJECTS, ['sysUpTime' => new Value(ValueType::TimeTicks, $seconds * 100)])));
        $wrap = 42_949_673;

        self::assertSame("CRITICAL: Restarted 10 minutes ago | 'uptime'=600s", $this->check($device(600), 'uptime')->output);
        self::assertSame(Status::Ok, $this->check($device(600), 'uptime', '--restarted-within=300')->status);

        // the same again, but it is only what SNMP has for it that has started again from zero
        $at = fn (float $now, int $uptime) => $this->check($device($uptime), 'uptime', '--host=other', now: $now)->output;
        self::assertStringStartsWith('OK: Up for 497 days', $at(1_800_000_000, $wrap - 300));
        self::assertStringStartsWith('OK: Up for 497 days', $at(1_800_000_600, 300));
        self::assertStringStartsWith('OK: Up for 497 days', $at(1_800_000_900, 600), 'It still knows the next time');
        self::assertStringStartsWith('CRITICAL: Restarted 1 minute', $at(1_800_001_200, 60), 'And this is a real one');
    }

    public function testPorts(): void
    {
        $ticks = fn (int $seconds) => new Value(ValueType::TimeTicks, $seconds * 100);
        $port = fn (int $admin, int $oper, int $changed, string $alias) => ['adminStatus' => $admin, 'operStatus' => $oper, 'lastChange' => $ticks($changed), 'alias' => $alias];
        $device = fn () => Values::open(Values::device(
            Values::ARISTA,
            [1 => 'et1', 2 => 'et2', 3 => 'et3', 4 => 'et4', 5 => 'et5'],
            Values::objects(Snmpv2Mib::OBJECTS, ['sysUpTime' => $ticks(1_000_000)]),
            Values::table(IfEntry::class, [
                1 => $port(1, 1, 1000, 'Core: core1'), 2 => $port(1, 2, 1000, 'Core: core2'), 3 => $port(2, 2, 1000, ''), 4 => $port(1, 1, 999_400, 'Member'), 5 => $port(1, 2, 1000, ''),
            ]),
            Values::table(AristaIfEntry::class, [5 => ['errDisabledReason' => 'bpduguard'], 1 => ['errDisabledReason' => '']]),
            Values::table(Dot3StatsEntry::class, [1 => ['duplexStatus' => 2], 4 => ['duplexStatus' => 3]]),
        ));

        $output = $this->check($device(), 'ports')->output;
        self::assertMatchesRegularExpression('/^CRITICAL: et2 \(Core: core2\): down for 11 days 13 hours; et5: the device has disabled it due to bpduguard; '
            . 'et1 \(Core: core1\): half duplex; et4 \(Member\): went up (10 minutes|9 minutes 59 seconds) ago \| \'up\'=2 \'down\'=2 \'shut down\'=1\n/', $output);

        self::assertSame('OK: 1 up, 1 down, 1 shut down', $this->check($device(), 'ports', '--ignore=core1|^et5$', '--changed-within=300', '--must-be-up=', '--no-perfdata')->output);
        self::assertSame('UNKNOWN: There are no interfaces to check', $this->check($device(), 'ports', '--interface=nothing')->output);
    }

    /**
     * What a port is for decides how much it matters that it is down. All of these have been for months.
     */
    #[TestWith(['', 'CRITICAL: et1 (Core: router2): down; et2 (Transit: Example (AS64500)): down; et3 (peering: IXP): down'])]
    #[TestWith(['--type=core', 'CRITICAL: et1 (Core: router2): down'])]
    #[TestWith(['--not-type=core,transit', 'CRITICAL: et3 (peering: IXP): down'])]
    #[TestWith(['--must-be-up=core: --type=core', 'UNKNOWN: --must-be-up cannot have core:.'])]
    #[TestWith(['--must-be-up=ptp', 'CRITICAL: et5 (PTP: office): down'])]
    #[TestWith(['--must-be-up=', 'OK: 0 up, 5 down, 2 shut down'])]
    #[TestWith(['--should-be-up=transit,peering --not-type=core', 'WARNING: et2 (Transit: Example (AS64500)): down; et3 (peering: IXP): down'])]
    #[TestWith(['--should-be-up=core,cust --must-be-up=core', 'CRITICAL: et1 (Core: router2): down; et4 (Cust: Someone): down'])]
    public function testPortsByType(string $options, string $expected): void
    {
        $down = fn (string $alias, int $admin = 1) => ['adminStatus' => $admin, 'operStatus' => 2, 'alias' => $alias];
        $device = Values::open(Values::device(Values::OTHER, [1 => 'et1', 2 => 'et2', 3 => 'et3', 4 => 'et4', 5 => 'et5', 6 => 'et6', 7 => 'et7'], Values::table(IfEntry::class, [
            1 => $down('Core: router2'), 2 => $down('Transit: Example (AS64500)'), 3 => $down('peering: IXP'), 4 => $down('Cust: Someone'), 5 => $down('PTP: office'),
            6 => $down('Core: not yet', 2), 7 => $down('', 2),
        ])));

        $output = $this->check($device, 'ports', '--no-perfdata', ...array_filter(explode(' ', $options)))->output;
        self::assertStringStartsWith($expected, strtok($output, "\n"));
        str_starts_with($expected, 'UNKNOWN') || self::assertSame($expected, strtok($output, "\n"));
    }

    /**
     * @param list<int> $up The ifIndex of those which are up. 1 and 2 are in the LAG 100, but 2 leaves it when it is down.
     */
    #[TestWith([[1, 2, 100], 'Core: router2', '', 'OK: 3 up, 0 down, 0 shut down'])]
    #[TestWith([[1, 100], 'Core: router2', '', 'WARNING: et2: down, but Po1 (Core: router2) is still up'])]
    #[TestWith([[1, 100], '', 'Core: router2 b', 'WARNING: et2 (Core: router2 b): down, but Po1 is still up'])]
    #[TestWith([[1, 100], 'Cust: Someone', '', 'OK: 1 up, 1 down, 0 shut down'])]
    #[TestWith([[], 'Core: router2', 'Core: router2 b', 'CRITICAL: Po1 (Core: router2): down'])]
    #[TestWith([[], '', 'Core: router2 b', 'CRITICAL: et2 (Core: router2 b): down'])]
    public function testPortsInLags(array $up, string $lag, string $port, string $expected): void
    {
        $row = fn (int $ifIndex, string $alias) => ['adminStatus' => 1, 'operStatus' => in_array($ifIndex, $up, true) ? 1 : 2, 'alias' => $alias];
        $isIn = in_array(2, $up, true);
        $device = Values::open(Values::device(
            Values::OTHER,
            [1 => 'et1', 2 => 'et2', 100 => 'Po1'],
            Values::table(IfEntry::class, [1 => $row(1, ''), 2 => $row(2, $port), 100 => ['type' => 161] + $row(100, $lag)]),
            Values::table(Dot3adAggPortEntry::class, [
                1 => ['aggregateOrIndividual' => 1, 'selectedAggID' => 100, 'attachedAggID' => 100],
                2 => ['aggregateOrIndividual' => 1, 'selectedAggID' => 100, 'attachedAggID' => $isIn ? 100 : 0],
            ]),
        ));

        self::assertSame($expected, strtok($this->check($device, 'ports', '--no-perfdata')->output, "\n"));
        if (str_starts_with($lag, 'Core')) {
            self::assertSame($expected, strtok($this->check($device, 'ports', '--no-perfdata', '--type=core')->output, "\n"), 'Its ports are too');
        }
    }

    /**
     * Every port comes up then, and there is a check for that
     */
    public function testPortsOfADeviceWhichHasJustStarted(): void
    {
        $ticks = fn (int $seconds) => new Value(ValueType::TimeTicks, $seconds * 100);
        $device = Values::open(Values::device(
            Values::OTHER,
            [1 => 'et1', 2 => 'et2'],
            Values::objects(Snmpv2Mib::OBJECTS, ['sysUpTime' => $ticks(3000)]),
            Values::table(IfEntry::class, [1 => ['operStatus' => 1, 'lastChange' => $ticks(60)], 2 => ['operStatus' => 1, 'lastChange' => $ticks(2000)]]),
        ));

        self::assertMatchesRegularExpression('/^WARNING: et2: went up 1[67] minutes \\d+ seconds ago$/', $this->check($device, 'ports', '--no-perfdata')->output);
    }

    public function testLagsWhichAreNotUsed(): void
    {
        $device = fn (string $alias) => Values::open(Values::device(
            Values::OTHER,
            [1 => 'gi1'],
            Values::table(IfEntry::class, [
                1000 => ['type' => 161, 'name' => 'Po1', 'adminStatus' => 1, 'operStatus' => 2, 'alias' => $alias], 1001 => ['type' => 161, 'name' => 'Po2', 'adminStatus' => 1, 'operStatus' => 1],
            ]),
            Values::table(Dot3adAggEntry::class, [1000 => ['actorAdminKey' => 1], 1001 => ['actorAdminKey' => 2]]),
        ));

        self::assertSame('OK: 1 LAG and 1 which is not used', $this->check($device(''), 'lags')->output);
        self::assertSame('CRITICAL: Po1 (To core1): down', $this->check($device('To core1'), 'lags')->output);
        self::assertSame('UNKNOWN: There are no LAGs to check, as nothing is in any of the 1 that it has', $this->check($device(''), 'lags', '--ignore=po2')->output);
    }

    public function testErrors(): void
    {
        $device = fn (int $errors, int $fcs, int $discards = 0) => Values::open(Values::device(
            Values::ARISTA,
            [1 => 'et1', 2 => 'et2'],
            Values::table(IfEntry::class, [1 => ['inErrors' => $errors, 'outErrors' => 0, 'outDiscards' => $discards, 'alias' => 'Member'], 2 => ['inErrors' => 7, 'outErrors' => 0]]),
            Values::table(Dot3StatsEntry::class, [1 => ['fcsErrors' => $fcs], 2 => ['fcsErrors' => 7]]),
        ));

        self::assertSame('OK: This is the first time, and so there is nothing to compare with yet', $this->check($device(10, 10), 'errors')->output);
        $this->age(300);
        self::assertSame("OK: 2 ports, with none in the last 5 minutes | 'errors'=0", $this->check($device(10, 10), 'errors')->output);
        $this->age(300);
        self::assertSame("WARNING: et1 (Member): 20 errors received in 5 minutes (FCS 15) | 'errors'=4", $this->check($device(30, 25), 'errors')->output);
        $this->age(60);
        self::assertSame("CRITICAL: et1 (Member): 200 errors received in 1 minute | 'errors'=200", $this->check($device(230, 25), 'errors', '--critical=150')->output);
        $this->age(60);
        self::assertSame("OK: 2 ports, with none in the last 1 minute | 'errors'=0", $this->check($device(230, 25), 'errors')->output);

        // another service for the same device has its own
        self::assertStringContainsString('first time', $this->check($device(230, 25), 'errors', '--interface=et1')->output);
        self::assertStringContainsString('first time', $this->check($device(230, 25, 5), 'errors', '--discards')->output);
        $this->age(60);
        self::assertStringStartsWith('WARNING: et1 (Member): 9 dropped going out in 1 minute', $this->check($device(230, 25, 14), 'errors', '--discards')->output);

        // a day later
        $this->age(100_000);
        self::assertStringContainsString('first time', $this->check($device(999, 999), 'errors')->output);
    }

    public function testTraffic(): void
    {
        $device = fn (int $in, int $out) => Values::open(Values::device(
            Values::OTHER,
            [1 => 'et1', 2 => 'et2'],
            Values::table(IfEntry::class, [1 => [
                'operStatus' => 1, 'highSpeed' => 1000, 'hcInOctets' => new Value(ValueType::Counter64, $in), 'hcOutOctets' => new Value(ValueType::Counter64, $out),
            ], 2 => ['operStatus' => 2]]),
        ));

        self::assertSame('OK: There is nothing to compare with yet', $this->check($device(0, 0), 'traffic')->output);
        $this->age(100);
        $output = $this->check($device(11_250_000_000, 1_250_000_000), 'traffic')->output;
        self::assertMatchesRegularExpression("/^WARNING: et1: 900 Mbps in, or 90% \\| 'et1 in'=(900|899)\\d+ 'et1 out'=(100|99)\\d+$/", $output);
        $this->age(100);
        self::assertSame("OK: 1 interface, and the busiest is et1: 0 bps in, or 0% | 'et1 in'=0 'et1 out'=0", $this->check($device(11_250_000_000, 1_250_000_000), 'traffic')->output);
    }

    public function testOpticsWithThresholds(): void
    {
        $row = ['wavelength' => 131000, 'temperature' => 43, 'txPower' => -2500, 'vendorName' => 'x'];
        $device = fn () => Values::open(Values::device(
            Values::MIKROTIK,
            [1 => 'sfp1', 2 => 'sfp2', 3 => 'sfp3'],
            Values::table(IfEntry::class, [1 => ['operStatus' => 1, 'alias' => 'Long'], 2 => ['operStatus' => 1], 3 => ['operStatus' => 2]]),
            Values::table(MtxrOpticalTableEntry::class, [
                1 => ['name' => 'sfp1', 'rxPower' => -19500] + $row, 2 => ['name' => 'sfp2', 'rxPower' => -5000] + $row, 3 => ['name' => 'sfp3', 'rxPower' => -39000] + $row,
            ]),
        ));

        self::assertSame(
            "CRITICAL: sfp1 (Long): light received is -19.50 dBm | 'sfp1 rx'=-19.5;-14:;-18: 'sfp1 tx'=-2.5 'sfp2 rx'=-5;-14:;-18: 'sfp2 tx'=-2.5",
            $this->check($device(), 'optics', '-w', '-14:', '-c', '-18:')->output,
        );
        self::assertSame('OK: 1 transceiver', $this->check($device(), 'optics', '-w', '-14:', '--ignore=long', '--no-perfdata')->output);
        self::assertSame('OK: 2 transceivers', $this->check($device(), 'optics', '--no-perfdata')->output);
    }

    /**
     * Only for a transceiver which has no limits of its own
     */
    #[TestWith([-19_500, 43, 'OK: 1 transceiver'])]
    #[TestWith([-20_500, 43, 'WARNING: sfp1: light received is -20.50 dBm'])]
    #[TestWith([-25_500, 43, 'CRITICAL: sfp1: light received is -25.50 dBm'])]
    #[TestWith([-5_000, -20, 'OK: 1 transceiver'])]
    #[TestWith([-5_000, 76, 'WARNING: sfp1: temperature is 76.00 C'])]
    #[TestWith([-5_000, 91, 'CRITICAL: sfp1: temperature is 91.00 C'])]
    public function testOpticsWithoutLimits(int $light, int $temperature, string $expected): void
    {
        $device = Values::open(Values::device(
            Values::MIKROTIK,
            [1 => 'sfp1'],
            Values::table(IfEntry::class, [1 => ['operStatus' => 1]]),
            Values::table(MtxrOpticalTableEntry::class, [1 => ['name' => 'sfp1', 'wavelength' => 131000, 'temperature' => $temperature, 'rxPower' => $light, 'txPower' => -2500]]),
        ));

        self::assertSame($expected, $this->check($device, 'optics', '--no-perfdata')->output);
    }

    #[TestWith([-20, 'OK: 1 temperature'])]
    #[TestWith([75, 'OK: 1 temperature'])]
    #[TestWith([76, 'WARNING: cpu-temperature is at 76 C'])]
    #[TestWith([91, 'CRITICAL: cpu-temperature is at 91 C'])]
    public function testTemperaturesWithoutLimits(int $value, string $expected): void
    {
        $device = Values::open(Values::device(Values::MIKROTIK, [], Values::table(MtxrGaugeTableEntry::class, [
            1 => ['name' => 'cpu-temperature', 'value' => $value, 'unit' => 1],
        ])));

        self::assertSame($expected, $this->check($device, 'hardware', '--no-perfdata')->output);
    }

    /**
     * These have limits, and so our defaults are not for them
     */
    public function testLimitsOfTheDeviceAreUsedFirst(): void
    {
        $device = Client::replay(self::DEVICES . '/arista-7280cr3a.txt')->device();

        self::assertStringNotContainsString(';~:75', $this->check($device, 'hardware')->output);
        self::assertStringNotContainsString('-20:', $this->check($device, 'optics')->output);
        self::assertStringContainsString("rx 1'=-3.93;-3: ", $this->check($device, 'optics', '--warning=-3:')->output);
    }

    public function testBgp(): void
    {
        $peers = fn (array $peers) => fn () => Values::open(Values::device(
            Values::ARISTA,
            [],
            Values::table(AristaBgp4V2PeerEntry::class, array_combine(array_map(fn (int $i) => self::PEER . $i, array_keys($peers)), $peers)),
            Values::table(AristaBgp4V2PrefixGaugesEntry::class, [self::PEER . '0.1.1' => ['inPrefixes' => 90, 'inPrefixesAccepted' => 90, 'outPrefixes' => 3, 'maxRoutes' => 100]]),
        ));
        $up = ['remoteAs' => 15169, 'state' => 6, 'adminStatus' => 2, 'fsmEstablishedTime' => 86400];
        $meta = ['remoteAs' => 32934, 'state' => 3, 'adminStatus' => 2, 'fsmEstablishedTime' => 7500, 'description' => 'Meta PNI', 'lastErrorCodeReceived' => 4, 'lastErrorSubCodeReceived' => 0];
        $shut = ['remoteAs' => 64500, 'state' => 1, 'adminStatus' => 1];
        $healthy = $peers([1 => $up, 2 => $shut]);

        self::assertSame("OK: 1 session up and 1 shut down | 'up'=1 'down'=0;0 'shut down'=1", $this->check($healthy(), 'bgp')->output);

        $one = $peers([1 => $up, 2 => $shut, 3 => $meta]);
        self::assertSame(
            'WARNING: BGP with Meta Platforms, Inc. (AS32934) at 192.0.2.3 [Meta PNI]: active for 2 hours 5 minutes, and the last error was Hold Timer Expired',
            $this->check($one(), 'bgp', '--no-perfdata')->output,
        );
        self::assertSame(Status::Critical, $this->check($one(), 'bgp', '--important=^AS32934$')->status);
        self::assertSame(Status::Warning, $this->check($one(), 'bgp', '--important=AS15169')->status);
        self::assertSame(Status::Critical, $this->check($one(), 'bgp', '--critical=0')->status);
        self::assertSame(Status::Ok, $this->check($one(), 'bgp', '--ignore=meta')->status);
        self::assertSame(Status::Ok, $this->check($one(), 'bgp', '--warning=1')->status);
        self::assertStringStartsWith('WARNING: BGP with AS32934 at 192.0.2.3', $this->check($one(), 'bgp', '--no-as-names')->output);
        self::assertSame(Status::Critical, $this->check($one(), 'bgp', '--peer=AS32934')->status, 'All of those that it is for are down');

        self::assertSame(
            'WARNING: BGP with Google LLC (AS15169) at 192.0.2.0: only came up 1 day ago; BGP with Google LLC (AS15169) at 192.0.2.0: only 90 prefixes; '
                . 'BGP with Google LLC (AS15169) at 192.0.2.0: 90% of its limit of 100 ipv4 unicast prefixes',
            explode("\n", $this->check($peers([$up])(), 'bgp', '--up-for=90000', '--min-prefixes=100', '--no-perfdata', '--ignore=x')->output)[0],
        );
        self::assertSame(
            'WARNING: BGP with Google LLC (AS15169) at 192.0.2.0: 90% of its limit of 100 ipv4 unicast prefixes',
            $this->check($peers([$up])(), 'bgp', '--no-perfdata')->output,
        );

        // and in the check for everything
        self::assertSame('CRITICAL: BGP session with 192.0.2.3 (Meta Platforms, Inc., AS32934): active', $this->check($one(), 'problems')->output);
        self::assertSame(Status::Ok, $this->check($one(), 'problems', '--skip=bgp')->status);
    }

    public function testRouting(): void
    {
        $router = fn () => Client::replay(__DIR__ . '/../../../docs/examples/network/core1.txt')->device();

        self::assertStringStartsWith('CRITICAL: OSPF neighbour 203.0.113.4: exchange-start', $this->check($router(), 'routing')->output);
        self::assertSame('OK: 1 of 1 active virtual routers', $this->check($router(), 'routing', '--skip=ospf,bfd,isis', '--no-perfdata')->output);
        self::assertSame(
            'CRITICAL: There should be at least 2 active virtual routers, and there is 1',
            $this->check($router(), 'routing', '--skip=ospf,bfd,isis', '--expect=vrrp:2', '--no-perfdata')->output,
        );
    }

    /**
     * Arista wants more rights for that than for the rest
     */
    public function testRoutingWithoutTheRightsForVrrp(): void
    {
        $router = fn () => new EapiClient(new FakeTransport([
            'show interfaces' => ['interfaces' => []],
            'show bfd peers' => ['vrfs' => ['default' => ['ipv4Neighbors' => ['192.0.2.2' => ['peerStats' => ['' => ['status' => 'up']]]]]]],
        ], ['show vrrp']))->device();

        self::assertSame('OK: 1 of 1 BFD sessions up', $this->check($router(), 'routing', '--no-perfdata')->output);
        self::assertStringStartsWith('UNKNOWN: Access denied. This user may not run: show vrrp', $this->check($router(), 'routing', '--expect=vrrp:1')->output);
    }

    public function testStack(): void
    {
        $stack = fn (int $members) => Values::open(Values::device(
            Values::JUNIPER,
            [],
            Values::table(JnxVirtualChassisMemberEntry::class, array_fill(0, $members, ['role' => 3])),
        ));

        self::assertSame('OK: 3 switches', $this->check($stack(3), 'stack', '--expect=members:3', '--no-perfdata')->output);
        self::assertSame('CRITICAL: There should be at least 3 switches in the stack, and there are 2', $this->check($stack(2), 'stack', '--expect=members:3', '--no-perfdata')->output);
        self::assertSame(Status::Critical, $this->check($stack(1), 'stack', '--expect=members:3')->status, 'One which has lost all of the others looks like it was never in one');
        self::assertSame(Status::Unknown, $this->check($stack(1), 'stack')->status);
    }

    public function testMlag(): void
    {
        $open = fn (array $output) => new EapiClient(new FakeTransport($output + ['show interfaces' => ['interfaces' => []]]))->device();
        $mlag = ['state' => 'active', 'negStatus' => 'connected', 'domainId' => 'pair1', 'peerLinkStatus' => 'up'];

        self::assertSame('OK: Domain pair1, with 0 LAGs', $this->check($open(['show mlag' => $mlag]), 'mlag')->output);
        self::assertSame('CRITICAL: MLAG: the link to the other switch is down', $this->check($open(['show mlag' => ['peerLinkStatus' => 'down'] + $mlag]), 'mlag')->output);
    }

    public function testConfig(): void
    {
        $device = fn () => Values::open(Values::device(Values::CISCO, [], Values::objects(Snmpv2Mib::OBJECTS, ['sysUpTime' => new Value(ValueType::TimeTicks, 1_000_000)]), Values::objects(CiscoConfigManMib::OBJECTS, [
            'ccmHistoryRunningLastChanged' => new Value(ValueType::TimeTicks, 500_000), 'ccmHistoryRunningLastSaved' => new Value(ValueType::TimeTicks, 400_000), 'ccmHistoryStartupLastChanged' => new Value(ValueType::TimeTicks, 400_000),
        ])));

        self::assertMatchesRegularExpression('/^WARNING: The config was changed 1 hour 2\d minutes ago, and has not been saved$/', $this->check($device(), 'config')->output);
        self::assertSame(Status::Ok, $this->check($device(), 'config', '--unsaved-for=7200')->status);
    }

    #[TestWith([new TimeoutException('192.0.2.1: No response'), 'UNKNOWN: No answer. 192.0.2.1: No response'])]
    #[TestWith([new AuthenticationException('Unknown user name'), 'UNKNOWN: Access denied. Unknown user name'])]
    #[TestWith([new \LogicException("Oops\nmore"), 'UNKNOWN: LogicException: Oops more in ChecksTest.php:'])]
    public function testWhenItGoesWrong(\Throwable $e, string $expected): void
    {
        $result = new Application(fn () => throw $e)->run(['hardware', '--host=192.0.2.1', '--community=secret']);

        self::assertSame(Status::Unknown, $result->status);
        self::assertStringStartsWith($expected, $result->output);
        self::assertStringNotContainsString('secret', $result->output);
    }

    /**
     * @param list<string> $arguments
     */
    #[TestWith([['bgp'], 'UNKNOWN: There is no --host'])]
    #[TestWith([['bpg', '--host=x'], 'UNKNOWN: There is no check called bpg'])]
    #[TestWith([['cpu', '--host=x', '--warnin=5'], 'UNKNOWN: There is no option --warnin here'])]
    #[TestWith([['cpu', '--host=x', '--important=5'], 'UNKNOWN: There is no option --important here'])]
    public function testMistakes(array $arguments, string $expected): void
    {
        $result = new Application(fn () => self::fail('There is no need to connect'))->run($arguments);

        self::assertSame(Status::Unknown, $result->status);
        self::assertStringStartsWith($expected, $result->output);
    }

    public function testHelp(): void
    {
        $application = new Application();
        $all = $application->run(['--help']);
        self::assertSame(Status::Unknown, $all->status, 'So that a service which is only this does not look as if all is well');

        foreach (array_keys(Application::CHECKS) as $check) {
            self::assertStringContainsString("    $check ", $all->output);
            $help = $application->run([$check, '--help'])->output;
            self::assertStringContainsString("check_parley $check --host", $help);
            self::assertStringContainsString('--credentials=FILE', $help);
            self::assertStringNotContainsString('..', str_replace('...', '', $help));
        }
        self::assertStringStartsWith('check_parley, using Parley ', $application->run(['--version'])->output);
    }

    public function testVerbose(): void
    {
        $output = $this->check(Client::replay(self::DEVICES . '/cisco.txt')->device(), 'ports', '-v')->output;

        self::assertStringContainsString("\nGi0/1 (Description of 10101): up", $output);
        self::assertSame(32, count(explode("\n", $output)));
    }

    private function check(Device $device, string $check, string|float ...$arguments): Result
    {
        $now = $arguments['now'] ?? null;
        unset($arguments['now']);

        return $this->application($device, $now === null ? null : (float) $now)->run([$check, '--host=192.0.2.1', "--state-dir=$this->state", ...array_values($arguments)]);
    }

    private function application(Device $device, ?float $now): Application
    {
        $names = ['AS32934' => 'FACEBOOK - Meta Platforms, Inc., US', 'AS15169' => 'GOOGLE - Google LLC, US'];

        return new Application(
            fn () => $device,
            fn (string $name) => isset($names[strtok($name, '.')]) ? ['1 | US | arin | 2004-08-24 | ' . $names[strtok($name, '.')]] : [],
            $now,
        );
    }

    /** As if what has been kept so far was from this long ago */
    private function age(int $seconds): void
    {
        foreach (glob("$this->state/*.json") ?: [] as $file) {
            $state = json_decode((string) file_get_contents($file), true);
            if (isset($state['interfaces'])) {
                $state['time'] -= $seconds;
                foreach ($state['interfaces'] as &$interface) {
                    $interface['counters']['time'] -= $seconds;
                }
                file_put_contents($file, json_encode($state, JSON_PRESERVE_ZERO_FRACTION));
            }
        }
    }
}
