<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp;

use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use PHPUnit\Framework\TestCase;

final class EngineTest extends TestCase
{
    public function testEngineIsOneRequest(): void
    {
        $transport = ReplayTransport::fromFile(__DIR__ . '/../../fixtures/router01.txt');
        $engine = new Client($transport)->engine();

        self::assertSame('80001f8880000aff01', (string) $engine->id);
        self::assertSame([12, 1234, null], [$engine->boots, $engine->time, $engine->maxMessageSize]);
        self::assertSame(
            '{"id":"80001f8880000aff01","boots":12,"time":1234,"maxMessageSize":null}',
            json_encode($engine, JSON_THROW_ON_ERROR),
        );
        self::assertCount(1, $transport->queries);
    }

    public function testADeviceWithNothing(): void
    {
        self::assertNull(new Client(new ReplayTransport([]))->engine()->id);
    }
}
