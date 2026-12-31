<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Eapi;

use OpenSolutions\Parley\Eapi\Client;
use OpenSolutions\Parley\Eapi\Exception\CommandException;
use OpenSolutions\Parley\Eapi\Exception\EapiException;
use OpenSolutions\Parley\Eapi\Transport\HttpTransport;
use OpenSolutions\Parley\Exception\AuthenticationException;
use OpenSolutions\Parley\Exception\TimeoutException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Uses PHP's own web server to pretend to be a device
 */
#[RequiresPhpExtension('curl')]
final class HttpTransportTest extends TestCase
{
    /** @var resource */
    private static $server;
    private static int $port;

    public static function setUpBeforeClass(): void
    {
        // whichever port is free
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        self::$port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/server.php'], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($server);
        self::$server = $server;

        for ($i = 0; $i < 100 && ($connection = @fsockopen('127.0.0.1', self::$port)) === false; $i++) {
            usleep(20_000);
        }
        if (is_resource($connection ?? null)) {
            fclose($connection);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        proc_close(self::$server);
    }

    public function testRun(): void
    {
        $output = self::transport()->run('show version');

        self::assertSame('POST', $output['method']);
        self::assertSame('runCmds', $output['request']['method']);
        self::assertSame(['version' => 'latest', 'cmds' => ['show version'], 'format' => 'json'], $output['request']['params']);
    }

    public function testTheSameConnectionCanBeUsedAfterAnError(): void
    {
        $transport = self::transport();
        try {
            $transport->run('show wrong');
            self::fail('Expected an exception');
        } catch (CommandException $e) {
            self::assertSame("show wrong: Invalid input (at token 1: 'wrong')", $e->getMessage());
        }

        self::assertSame('POST', $transport->run('show version')['method']);
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    #[TestWith(['show secret', AuthenticationException::class])]
    #[TestWith(['show nonsense', EapiException::class])]
    #[TestWith(['show slow', TimeoutException::class])]
    public function testFailures(string $command, string $exception): void
    {
        $this->expectException($exception);
        self::transport(timeout: 0.5)->run($command);
    }

    public function testTheWrongPassword(): void
    {
        try {
            self::transport('not this')->run('show version');
            self::fail('Expected an exception');
        } catch (AuthenticationException $e) {
            self::assertStringNotContainsString('not this', (string) $e);
        }
    }

    public function testSomethingElseThere(): void
    {
        $this->expectException(EapiException::class);
        $this->expectExceptionMessage('127.0.0.1: HTTP status 404');
        new HttpTransport('http://127.0.0.1:' . self::$port . '/', 'nms', 'pass:word')->run('show version');
    }

    public function testNothingThere(): void
    {
        $this->expectException(EapiException::class);
        new HttpTransport('http://127.0.0.1:1/command-api', 'nms', 'x', 2)->run('show version');
    }

    /**
     * The certificate is not checked if this is not even HTTPS, and so this is that it never uses HTTP instead
     */
    public function testAlwaysUsesHttps(): void
    {
        $this->expectException(EapiException::class);
        Client::https('127.0.0.1', 'nms', 'pass:word', self::$port, verify: false)->device()->name;
    }

    #[TestWith(['192.0.2.1:443'])]
    #[TestWith(['user@192.0.2.1'])]
    #[TestWith(['192.0.2.1/path'])]
    #[TestWith([''])]
    public function testInvalidHosts(string $host): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Client::https($host, 'nms', 'x');
    }

    #[TestWith(['configure'])]
    #[TestWith(['reload'])]
    #[TestWith(['showtime'])]
    #[TestWith(["show version\nreload"])]
    #[TestWith(['show version | redirect flash:x'])]
    #[TestWith(['show version > flash:x'])]
    public function testOnlyShowCommands(string $command): void
    {
        $client = new Client($transport = new FakeTransport([]));
        try {
            $client->show($command);
            self::fail('Expected an exception');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $transport->commands);
        }
    }

    private static function transport(string $password = 'pass:word', float $timeout = 5): HttpTransport
    {
        return new HttpTransport('http://127.0.0.1:' . self::$port . '/command-api', 'nms', $password, $timeout);
    }
}
