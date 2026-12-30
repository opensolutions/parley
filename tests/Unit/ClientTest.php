<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Unit;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Transport\ReplayTransport;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private const string RECORDING = __DIR__ . '/../fixtures/router01.txt';

    public function testInterfaces(): void
    {
        $router01 = Client::replay(self::RECORDING);

        self::assertSame([1, 2, 10], array_keys(iterator_to_array($router01->interfaces())));
        self::assertSame('ge-0/0/1', $router01->interface(2)->name);
    }

    public function testSystemAndEngineAreOneRequestEach(): void
    {
        $transport = ReplayTransport::fromFile(self::RECORDING);
        $router01 = new Client($transport);

        $system = $router01->system();
        self::assertSame(['router01', 'noc@example.com'], [$system->name, $system->contact]);
        self::assertCount(1, $transport->queries);

        $engine = $router01->engine();
        self::assertSame([12, 1234], [$engine->boots, $engine->time]);
        self::assertCount(2, $transport->queries);
    }
}
