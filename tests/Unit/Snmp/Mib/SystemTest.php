<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Mib;

use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\Snmpv2Mib\SnmpEnableAuthenTraps;
use PHPUnit\Framework\TestCase;

/**
 * SNMPv2-MIB and SNMP-FRAMEWORK-MIB
 */
final class SystemTest extends TestCase
{
    private Client $client;

    protected function setUp(): void
    {
        $this->client = Client::replay(__DIR__ . '/../../../fixtures/router01.txt');
    }

    public function testSystem(): void
    {
        $mib = $this->client->mibs()->snmpv2Mib();

        self::assertSame('Test router, v1', $mib->sysDescr());
        self::assertSame('1.3.6.1.4.1.8072.3.2.10', $mib->sysObjectID());
        self::assertSame(1234.56, $mib->sysUpTime()?->seconds);
        self::assertSame('noc@example.com', $mib->sysContact());
        self::assertSame('router01', $mib->sysName());
        self::assertSame('', $mib->sysLocation(), 'Set but empty, rather than missing');
        self::assertSame(6, $mib->sysServices());
        self::assertSame(SnmpEnableAuthenTraps::disabled, $mib->snmpEnableAuthenTraps());
        self::assertNull($mib->snmpInPkts());
    }

    public function testATableWhoseIndexIsNotAccessible(): void
    {
        $mib = $this->client->mibs()->snmpv2Mib();
        $rows = [];
        foreach ($mib->sysORTable() as $key => $row) {
            $rows[$key] = [$row->index, $row->id, $row->upTime?->ticks];
        }

        self::assertSame([1 => [1, '1.3.6.1.6.3.1', 3], 2 => [2, '1.3.6.1.2.1.31', 4]], $rows);
        self::assertSame('The IF-MIB', $mib->sysOREntry(2)->descr);
    }

    public function testEngine(): void
    {
        $mib = $this->client->mibs()->snmpFrameworkMib();

        self::assertSame('80001f8880000aff01', (string) $mib->snmpEngineID());
        self::assertSame(12, $mib->snmpEngineBoots());
        self::assertSame(1234, $mib->snmpEngineTime());
        self::assertNull($mib->snmpEngineMaxMessageSize());
    }
}
