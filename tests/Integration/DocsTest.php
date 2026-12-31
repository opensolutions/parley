<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Integration;

use OpenSolutions\Parley\Snmp\Client;
use PHPUnit\Framework\TestCase;

final class DocsTest extends TestCase
{
    /**
     * Nothing is sent to a device until something is asked for
     */
    public function testConnecting(): void
    {
        $client = (static function (string $file): Client {
            require $file;

            return $client;
        })(__DIR__ . '/../../docs/examples/connect.php');

        self::assertInstanceOf(Client::class, $client);
    }
}
