<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Tools;

use OpenSolutions\Parley\Snmp\Mib;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Snmp\Type\PhysAddress;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;
use OpenSolutions\Parley\Tools\MibGenerator;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Generates classes from a small MIB, in the form output by pysmi, with the awkward cases that IF-MIB does not have
 */
final class MibGeneratorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/opensolutions-parley-test-' . bin2hex(random_bytes(8));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach ([...glob("$this->directory/*/*"), ...glob("$this->directory/*")] as $path) {
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        rmdir($this->directory);
    }

    #[RunInSeparateProcess]
    public function testGeneratedClassesWork(): void
    {
        $log = $this->generate(self::modules(), ['TEST-MIB']);

        self::assertContains('Merged thingXTable into thingEntry', $log);
        self::assertContains('Skipped oldTable: deprecated', $log);
        self::assertContains('Skipped testObsolete: obsolete', $log);
        self::assertContains('Skipped testTrapOnly: accessible-for-notify', $log);

        foreach ([...glob("$this->directory/*Mib/*.php"), "$this->directory/TestMib.php"] as $file) {
            require $file;
        }

        $integer = fn (int $value) => new Value(ValueType::Integer, $value);
        $mib = new Mib\TestMib(new ReplayTransport([
            '1.9.1.0' => new Value(ValueType::Counter64, 5),
            '1.9.8.0' => new Value(ValueType::OctetString, "\x80\x80"),
            '1.9.2.1.3.7.97.98' => $integer(2),
            '1.9.2.1.4.7.97.98' => $integer(1),
            '1.9.2.1.10.7.97.98' => new Value(ValueType::Counter64, 123),
            '1.9.3.1.1.7.97.98' => new Value(ValueType::OctetString, 'alias'),
            '1.9.5.1.3.0.0.94.0.83.1.97.98' => $integer(9),
        ]));

        self::assertSame(5, $mib->testCounter());
        self::assertSame(['first', 'ninth'], array_column($mib->testBits(), 'name'), 'The first bit is the most significant');
        self::assertSame(['1.9.9' => 'testIdentity'], Mib\TestMib::IDENTITIES);
        self::assertFalse(method_exists($mib, 'testObsolete'));
        self::assertFalse(method_exists($mib, 'testTrapOnly'));
        self::assertCount(1, $mib->thingTable());

        $thing = $mib->thingEntry(7, 'ab');
        self::assertSame(7, $thing->group);
        self::assertSame('ab', $thing->name, 'An index with an implied length');
        self::assertSame('upAndAway', $thing->status->name, 'PHP does not allow hyphens in names');
        self::assertSame('auto', $thing->mode->name, 'A type from another MIB');
        self::assertSame(123, $thing->hcBytes);
        self::assertSame('alias', $thing->xAlias, 'A column from a table which augments this one');

        self::assertSame(
            ['class_' => 1, 'upAndAway' => 2, 'down' => 10],
            array_column(Mib\TestMib\ThingStatus::cases(), 'value', 'name'),
        );
        self::assertSame(
            ['status', 'mode', 'hcBytes', 'xAlias'],
            array_keys(Mib\TestMib\ThingEntry::COLUMNS),
            'In OID order, without those which are not accessible',
        );

        // indexes with fixed lengths
        $mac = new PhysAddress("\x00\x00\x5E\x00\x53\x01");
        self::assertSame(9, $mib->macEntry($mac, 'ab')->port);
        self::assertEquals([$mac], array_map(fn ($row) => $row->address, array_values([...$mib->macTable()])));
    }

    public function testStaleClassesAreRemovedButHandWrittenOnesAreNot(): void
    {
        $this->generate(self::modules(), ['TEST-MIB']);
        file_put_contents("$this->directory/HandWritten.php", "<?php\n");
        self::assertFileExists("$this->directory/TestMib/ThingEntry.php");

        $this->generate(['OTHER-MIB' => self::minimalModule()], ['OTHER-MIB']);

        self::assertFileDoesNotExist("$this->directory/TestMib.php");
        self::assertFileDoesNotExist("$this->directory/TestMib/ThingEntry.php");
        self::assertFileExists("$this->directory/HandWritten.php");
        self::assertStringContainsString('function otherMib(): OtherMib', file_get_contents("$this->directory/Mibs.php"));
    }

    #[TestWith(['IF-MIB', 'ifMib', 'IfMib'])]
    #[TestWith(['SNMPv2-MIB', 'snmpv2Mib', 'Snmpv2Mib'])]
    #[TestWith(['SNMP-FRAMEWORK-MIB', 'snmpFrameworkMib', 'SnmpFrameworkMib'])]
    #[TestWith(['IEEE8023-LAG-MIB', 'ieee8023LagMib', 'Ieee8023LagMib'])]
    #[TestWith(['IANAifType-MIB', 'iANAifTypeMib', 'IANAifTypeMib'])]
    public function testClassNames(string $mib, string $method, string $class): void
    {
        $this->generate([$mib => self::minimalModule()], [$mib]);

        self::assertFileExists("$this->directory/$class.php");
        self::assertStringContainsString("function $method(): $class", file_get_contents("$this->directory/Mibs.php"));
    }

    public function testJustSomeTables(): void
    {
        $this->generate(self::modules(), ['TEST-MIB' => ['macTable']]);

        $class = file_get_contents("$this->directory/TestMib.php");
        self::assertStringContainsString('function macTable()', $class);
        self::assertStringNotContainsString('function thingTable()', $class);
        self::assertStringNotContainsString('function testCounter()', $class);
        self::assertFileDoesNotExist("$this->directory/TestMib/ThingEntry.php");
    }

    public function testATableWhichDoesNotExist(): void
    {
        $this->expectExceptionObject(new \LogicException('TEST-MIB does not have nopeTable'));
        $this->generate(self::modules(), ['TEST-MIB' => ['nopeTable']]);
    }

    #[RunInSeparateProcess]
    public function testDateAndTime(): void
    {
        $module = self::minimalModule();
        $module['x']['syntax']['type'] = 'DateAndTime';
        $this->generate(['TEST-MIB' => $module], ['TEST-MIB']);
        require "$this->directory/TestMib.php";

        $get = fn (string $bytes) => new Mib\TestMib(new ReplayTransport(['1.9.0' => new Value(ValueType::OctetString, $bytes)]))
            ->x()?->format('Y-m-d H:i:s.v P');

        self::assertSame('2026-12-30 17:05:09.300 +01:30', $get("\x07\xEA\x0C\x1E\x11\x05\x09\x03+\x01\x1E"));
        self::assertStringStartsWith('2026-12-30 17:05:09.300', $get("\x07\xEA\x0C\x1E\x11\x05\x09\x03"));
        self::assertNull($get(str_repeat("\0", 8)), 'All zeros is never');
        self::assertNull($get(''));
    }

    public function testAnUnknownTypeIsAnErrorRatherThanAGuess(): void
    {
        $modules = self::modules();
        $modules['TEST-MIB']['testCounter']['syntax'] = ['type' => 'Mystery'];

        $this->expectExceptionObject(new \LogicException('Unsupported type Mystery for testCounter in TEST-MIB'));
        $this->generate($modules, ['TEST-MIB']);
    }

    /**
     * @return list<string>
     */
    private function generate(array $modules, array $mibs): array
    {
        return new MibGenerator($modules, $this->directory)->generate($mibs);
    }

    private static function minimalModule(): array
    {
        return ['imports' => [], 'x' => [
            'name' => 'x',
            'nodetype' => 'scalar',
            'oid' => '1.9',
            'status' => 'current',
            'maxaccess' => 'read-only',
            'syntax' => ['type' => 'Integer32'],
        ]];
    }

    private static function modules(): array
    {
        $object = fn (string $name, string $nodeType, string $oid, array $extra = []) => [$name => [
            'name' => $name,
            'nodetype' => $nodeType,
            'oid' => $oid,
            'status' => 'current',
            'maxaccess' => $nodeType === 'table' || $nodeType === 'row' ? 'not-accessible' : 'read-only',
            'description' => "About $name. More about it.",
            ...$extra,
        ]];
        $column = fn (string $name, string $oid, string $type, array $extra = [])
            => $object($name, 'column', $oid, ['syntax' => ['type' => $type], ...$extra]);
        $enum = fn (array $values) => ['syntax' => ['type' => 'INTEGER', 'constraints' => ['enumeration' => $values]]];
        $index = fn (string $name, int $implied = 0) => ['module' => 'TEST-MIB', 'object' => $name, 'implied' => $implied];
        $hidden = ['maxaccess' => 'not-accessible'];

        return [
            'TEST-MIB' => [
                'imports' => ['class' => 'imports', 'OTHER-MIB' => ['OtherMode']],
                ...$object('testCounter', 'scalar', '1.9.1', ['syntax' => ['type' => 'Counter64']]),
                ...$object('testBits', 'scalar', '1.9.8', [
                    'syntax' => ['type' => 'Bits', 'bits' => ['first' => 0, 'eighth' => 7, 'ninth' => 8]],
                ]),
                'testIdentity' => ['class' => 'objectidentity', 'name' => 'testIdentity', 'oid' => '1.9.9'],
                ...$object('testObsolete', 'scalar', '1.9.6', ['syntax' => ['type' => 'Integer32'], 'status' => 'obsolete']),
                ...$object('testTrapOnly', 'scalar', '1.9.7', [
                    'syntax' => ['type' => 'Integer32'],
                    'maxaccess' => 'accessible-for-notify',
                ]),

                ...$object('thingTable', 'table', '1.9.2'),
                ...$object('thingEntry', 'row', '1.9.2.1', ['indices' => [$index('thingGroup'), $index('thingName', 1)]]),
                // out of order as pysmi sorts by name
                ...$column('thingHCBytes', '1.9.2.1.10', 'Counter64'),
                ...$column('thingGroup', '1.9.2.1.1', 'Integer32', $hidden),
                ...$column('thingName', '1.9.2.1.2', 'DisplayString', $hidden),
                ...$column('thingStatus', '1.9.2.1.3', 'INTEGER', $enum(['class' => 1, 'down' => 10, 'up-and-away' => 2])),
                ...$column('thingMode', '1.9.2.1.4', 'OtherMode'),

                ...$object('thingXTable', 'table', '1.9.3'),
                ...$object('thingXEntry', 'row', '1.9.3.1', ['augmention' => $index('thingEntry')]),
                ...$column('thingXAlias', '1.9.3.1.1', 'DisplayString'),

                ...$object('oldTable', 'table', '1.9.4', ['status' => 'deprecated']),

                ...$object('macTable', 'table', '1.9.5'),
                ...$object('macEntry', 'row', '1.9.5.1', ['indices' => [$index('macAddress'), $index('macKey')]]),
                ...$column('macAddress', '1.9.5.1.1', 'MacAddress', $hidden),
                ...$column('macKey', '1.9.5.1.2', 'OCTET STRING', [
                    'syntax' => ['type' => 'OCTET STRING', 'constraints' => ['size' => [['min' => 2, 'max' => 2]]]],
                    ...$hidden,
                ]),
                ...$column('macPort', '1.9.5.1.3', 'Integer32'),
            ],
            'OTHER-MIB' => [
                'imports' => ['class' => 'imports'],
                'OtherMode' => [
                    'name' => 'OtherMode',
                    'type' => ['type' => 'INTEGER', 'constraints' => ['enumeration' => ['auto' => 1, 'manual' => 2]]],
                ],
            ],
        ];
    }
}
