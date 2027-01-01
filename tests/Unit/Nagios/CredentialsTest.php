<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Nagios;

use Parley\Nagios\Credentials;
use Parley\Nagios\Options;
use Parley\Nagios\UsageException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CredentialsTest extends TestCase
{
    private const string FILE = <<<'INI'
        ; a comment
        [default]
        community = "a;b $c #d = !{}"

        [v3]
        user = nms
        auth = SHA256
        auth-password = 'one "two" three'
        priv-password = "x'y"

        [192.0.2.9]
        protocol = eapi
        user = api
        password = secret
        verify = no
        port = 8443
        INI;

    private string $file;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'parley');
        file_put_contents($this->file, self::FILE);
        chmod($this->file, 0o640);
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testDefault(): void
    {
        $credentials = $this->find('192.0.2.1');

        self::assertSame(['snmp', '2c', 161, 2.0], [$credentials->protocol(), $credentials->snmpVersion(), $credentials->port(161), $credentials->requestTimeout(2)]);
        self::assertSame('a;b $c #d = !{}', $credentials->get('community'));
        self::assertTrue($credentials->verify());
    }

    public function testProfile(): void
    {
        $credentials = $this->find('192.0.2.1', '--profile=v3');

        self::assertSame(['3', 'sha256', 'aes'], [$credentials->snmpVersion(), $credentials->auth(), $credentials->priv()]);
        self::assertSame(['one "two" three', "x'y", null], [$credentials->get('auth-password'), $credentials->get('priv-password'), $credentials->get('community')]);
    }

    public function testASectionForAHost(): void
    {
        $credentials = $this->find('192.0.2.9');

        self::assertSame(['eapi', 'api', 8443, false], [$credentials->protocol(), $credentials->get('user'), $credentials->port(443), $credentials->verify()]);
    }

    public function testTheCommandLineIsUsedFirst(): void
    {
        self::assertSame('other', $this->find('192.0.2.1', '--community=other')->get('community'));
        self::assertSame('1', $this->find('192.0.2.1', '--snmp-version=1')->snmpVersion());
    }

    public function testEveryOtherUserCanReadTheFile(): void
    {
        chmod($this->file, 0o644);

        $this->expectException(UsageException::class);
        $this->expectExceptionMessage('chmod o-rwx');
        $this->find('192.0.2.1');
    }

    #[TestWith(["[default]\ncomunity = public", 'comunity'])]
    #[TestWith(['community = public', 'needs to be in a section'])]
    #[TestWith(["[default\ncommunity = public", 'not in the right format'])]
    public function testMistakesInTheFile(string $contents, string $message): void
    {
        file_put_contents($this->file, $contents);

        $this->expectException(UsageException::class);
        $this->expectExceptionMessage($message);
        $this->find('192.0.2.1');
    }

    public function testOtherMistakes(): void
    {
        foreach ([
            fn () => $this->find('192.0.2.1', '--profile=nothing'),
            fn () => $this->find('192.0.2.1', '--credentials=/nowhere'),
            fn () => $this->find('192.0.2.1')->require('password', 'eAPI'),
            fn () => $this->find('192.0.2.1', '--protocol=telnet')->protocol(),
            fn () => $this->find('192.0.2.1', '--port=99999')->port(161),
            fn () => $this->find('192.0.2.1', '--verify=/nowhere')->verify(),
            fn () => $this->find('192.0.2.1', '--request-timeout=soon')->requestTimeout(1),
            fn () => Credentials::find(self::options(['--profile=v3']), '192.0.2.1'),
        ] as $mistake) {
            try {
                $mistake();
                self::fail('Expected an exception');
            } catch (UsageException $e) {
                self::assertStringNotContainsString('secret', $e->getMessage());
            }
        }
    }

    public function testTheExample(): void
    {
        $file = (string) file_get_contents(__DIR__ . '/../../../nagios/credentials.example.ini');
        file_put_contents($this->file, $file);

        self::assertSame('public', $this->find('192.0.2.1')->get('community'));
        self::assertSame(['3', 'sha256', 'and this'], [$this->find('x', '--profile=v3')->snmpVersion(), $this->find('x', '--profile=v3')->auth(), $this->find('x', '--profile=v3')->get('priv-password')]);
        self::assertSame(['eapi', false], [$this->find('x', '--profile=eapi')->protocol(), $this->find('x', '--profile=eapi')->verify()]);
    }

    private function find(string $host, string ...$arguments): Credentials
    {
        return Credentials::find(self::options(["--credentials=$this->file", ...array_values($arguments)]), $host);
    }

    /**
     * @param list<string> $arguments
     */
    private static function options(array $arguments): Options
    {
        return Options::parse($arguments, Credentials::options());
    }
}
