<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit\Device;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Transport\ReplayTransport;
use OpenSolutions\Snmp\Value;
use OpenSolutions\Snmp\ValueType;
use PHPUnit\Framework\TestCase;

/**
 * System and Engine
 */
final class ObjectGroupTest extends TestCase
{
    /**
     * Check that each property is requested and is the right object, using a different value for each
     */
    public function testTheseAreTheSameObjectsAsInTheMibs(): void
    {
        $values = [];
        foreach (range(1, 7) as $i) {
            $values["1.3.6.1.2.1.1.$i.0"] = new Value(ValueType::Integer, 100 + $i);
            $values["1.3.6.1.6.3.10.2.1.$i.0"] = new Value(ValueType::Integer, 200 + $i);
        }
        $client = new Client(new ReplayTransport($values));

        $mib = $client->mibs()->snmpv2Mib();
        $system = $client->system();
        self::assertSame($mib->sysDescr(), $system->description);
        self::assertSame($mib->sysObjectID(), $system->objectId);
        self::assertEquals($mib->sysUpTime(), $system->uptime);
        self::assertSame($mib->sysContact(), $system->contact);
        self::assertSame($mib->sysName(), $system->name);
        self::assertSame($mib->sysLocation(), $system->location);
        self::assertSame($mib->sysServices(), $system->services);

        $mib = $client->mibs()->snmpFrameworkMib();
        $engine = $client->engine();
        self::assertEquals($mib->snmpEngineID(), $engine->id);
        self::assertSame($mib->snmpEngineBoots(), $engine->boots);
        self::assertSame($mib->snmpEngineTime(), $engine->time);
        self::assertSame($mib->snmpEngineMaxMessageSize(), $engine->maxMessageSize);
        self::assertSame(204, $engine->maxMessageSize);
    }

    public function testWhatTheDeviceDoesNotHaveIsNull(): void
    {
        $client = new Client(new ReplayTransport([]));

        self::assertNull($client->system()->name);
        self::assertNull($client->system()->uptime);
        self::assertNull($client->engine()->id);
        self::assertNull($client->engine()->boots);
    }

    public function testTheEngineIdIsReadable(): void
    {
        $engine = Client::replay(__DIR__ . '/../../fixtures/router01.txt')->engine();

        self::assertSame('80001f8880000aff01', (string) $engine->id);
        self::assertSame("\x80\x00\x1F\x88\x80\x00\x0A\xFF\x01", $engine->id?->bytes);
        self::assertSame(
            '{"id":"80001f8880000aff01","boots":12,"time":1234,"maxMessageSize":null}',
            json_encode($engine, JSON_THROW_ON_ERROR),
        );
    }
}
