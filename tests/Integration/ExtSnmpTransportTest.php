<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Tests\Integration;

use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Exception\AuthenticationException;
use OpenSolutions\Snmp\Exception\NoSuchRowException;
use OpenSolutions\Snmp\Exception\SnmpException;
use OpenSolutions\Snmp\Exception\TimeoutException;
use OpenSolutions\Snmp\Mib\IANAifTypeMib\IANAifType;
use OpenSolutions\Snmp\Mib\IfMib\IfOperStatus;
use OpenSolutions\Snmp\Security\Auth;
use OpenSolutions\Snmp\Security\Priv;
use OpenSolutions\Snmp\Transport\ReplayTransport;
use OpenSolutions\Snmp\ValueType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Queries the SNMP agent in the Vagrant VM. The logins are in tools/vagrant/bootstrap.sh.
 */
#[RequiresPhpExtension('snmp')]
final class ExtSnmpTransportTest extends TestCase
{
    private const string HOST = '127.0.0.1';
    private const string AUTH = 'authpass1234';
    private const string PRIV = 'privpass1234';

    /**
     * @return iterable<string, array{\Closure(): Client}>
     */
    public static function clients(): iterable
    {
        yield 'v1' => [fn () => Client::v1(self::HOST, 'public')];
        yield 'v2c' => [fn () => Client::v2c(self::HOST, 'public')];
        yield 'v3 noAuthNoPriv' => [fn () => Client::v3(self::HOST, 'noauth')];
        yield 'v3 authNoPriv' => [fn () => Client::v3(self::HOST, 'auth', Auth::sha256(self::AUTH))];
        yield 'v3 authPriv' => [
            fn () => Client::v3(self::HOST, 'priv', Auth::sha256(self::AUTH), Priv::aes128(self::PRIV)),
        ];
    }

    /**
     * @param \Closure(): Client $client
     */
    #[DataProvider('clients')]
    public function testEveryVersionAndSecurityLevel(\Closure $client): void
    {
        $client = $client();
        $interfaces = iterator_to_array($client->mibs()->ifMib()->ifTable());

        self::assertCount($client->mibs()->ifMib()->ifNumber(), $interfaces);
        self::assertSame('lo', $interfaces[1]->name);
        self::assertSame(IfOperStatus::up, $interfaces[1]->operStatus);
        self::assertSame(IANAifType::softwareLoopback, $interfaces[1]->type);
        self::assertSame('lo', $client->mibs()->ifMib()->ifEntry(1)->name, 'A single row, including objects that the agent lacks');
    }

    public function testOnlyV1Lacks64BitCounters(): void
    {
        self::assertNull(Client::v1(self::HOST, 'public')->mibs()->ifMib()->ifEntry(1)->hcInOctets);
        self::assertIsInt(Client::v2c(self::HOST, 'public')->mibs()->ifMib()->ifEntry(1)->hcInOctets);
    }

    #[TestWith(['localhost'])]
    #[TestWith(['::1'])]
    #[TestWith(['[::1]'])]
    public function testHosts(string $host): void
    {
        self::assertSame('lo', Client::v2c($host, 'public')->mibs()->ifMib()->ifEntry(1)->name);
    }

    public function testSystemAndEngine(): void
    {
        $client = Client::v2c(self::HOST, 'public');
        $system = $client->device()->system;
        $engine = $client->device()->engine;

        self::assertStringStartsWith('Linux ', $system->description);
        self::assertSame(gethostname(), $system->name);
        self::assertSame('1.3.6.1.4.1.8072.3.2.10', $system->objectId);
        self::assertGreaterThan(0, $system->uptime->ticks);
        self::assertContains('1.3.6.1.2.1.4', array_map(fn ($row) => $row->id, [...$client->mibs()->snmpv2Mib()->sysORTable()]));

        self::assertGreaterThan(0, $engine->boots);
        self::assertEqualsWithDelta($system->uptime->seconds, $engine->time, 5);
        // net-snmp's enterprise number is 8072, and the first bit is always set
        self::assertStringStartsWith('80001f88', (string) $engine->id);
    }

    /**
     * snmpwalk is an independent check of every OID, type and value
     */
    public function testMatchesSnmpwalk(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'snmpwalk');

        try {
            exec("snmpwalk -v2c -c public -m '' -Onx " . self::HOST . ' .1.3.6.1.2.1 > ' . escapeshellarg($file), result_code: $status);
            self::assertSame(0, $status, 'snmpwalk failed');
            $expected = ReplayTransport::fromFile($file)->walk('1.3.6.1.2.1');
        } finally {
            unlink($file);
        }

        $actual = Client::v2c(self::HOST, 'public')->transport->walk('1.3.6.1.2.1');
        $compared = 0;

        foreach ($expected as $oid => $value) {
            // processes and connections can come and go between the two
            if (!isset($actual[$oid])) {
                continue;
            }

            self::assertSame($value->type, $actual[$oid]->type, $oid);

            // HOST-RESOURCES-MIB has the current time and the running processes, and numbers are often counters
            $canChange = str_starts_with($oid, '1.3.6.1.2.1.25.')
                || !in_array($value->type, [ValueType::OctetString, ValueType::ObjectIdentifier, ValueType::IpAddress], true);

            if (!$canChange) {
                self::assertSame($value->raw, $actual[$oid]->raw, $oid);
            } else {
                self::assertSame(gettype($value->raw), gettype($actual[$oid]->raw), $oid);
            }
            $compared++;
        }

        self::assertGreaterThan(1000, $compared);
        self::assertGreaterThan(0.9 * count($expected), $compared);
    }

    #[DataProvider('clients')]
    public function testWhatTheDeviceDoesNotHaveIsOmitted(\Closure $client): void
    {
        $transport = $client()->transport;

        self::assertSame([], $transport->get([]));
        self::assertSame([], $transport->get(['1.3.6.1.2.1.99.9.0']));
        self::assertSame([], $transport->walk('1.3.6.1.2.1.99'));
        self::assertSame([], $transport->walk('1.3.6.1.7'), 'Past the end of the MIB');
        self::assertSame([], $transport->walk('1.3.6.1.2.1.1.5.0'), 'An object, rather than something with objects below it');
        self::assertSame(
            ['1.3.6.1.2.1.1.5.0'],
            array_keys($transport->get(['1.3.6.1.2.1.99.9.0', '1.3.6.1.2.1.1.5.0'])),
        );
    }

    public function testMoreOidsThanFitInOneRequest(): void
    {
        $transport = Client::v2c(self::HOST, 'public')->transport;
        $oids = array_keys($transport->walk('1.3.6.1.2.1.1'));

        self::assertGreaterThan(20, count($oids), 'ExtSnmpTransport::MAX_OIDS');
        self::assertSame($oids, array_keys($transport->get($oids)));
    }

    public function testARowWhichDoesNotExist(): void
    {
        $this->expectException(NoSuchRowException::class);
        Client::v2c(self::HOST, 'public')->mibs()->ifMib()->ifEntry(99);
    }

    public function testAWrongCommunityIsATimeout(): void
    {
        $this->expectExceptionObject(new TimeoutException('127.0.0.1: No response'));
        Client::v2c(self::HOST, 'wrong', timeout: 0.2, retries: 0)->mibs()->ifMib()->ifNumber();
    }

    public function testThePortIsUsed(): void
    {
        $this->expectException(TimeoutException::class);
        Client::v2c(self::HOST, 'public', port: 1162, timeout: 0.2, retries: 0)->mibs()->ifMib()->ifNumber();
    }

    /**
     * In its own process as net-snmp remembers the right passphrase from other tests
     */
    #[RunInSeparateProcess]
    public function testAWrongAuthenticationPassphrase(): void
    {
        $this->expectException(AuthenticationException::class);
        Client::v3(self::HOST, 'auth', Auth::sha256('wrongwrong'), retries: 0)->mibs()->ifMib()->ifNumber();
    }

    #[RunInSeparateProcess]
    public function testAWrongEncryptionPassphraseIsATimeout(): void
    {
        $this->expectException(TimeoutException::class);
        Client::v3(self::HOST, 'priv', Auth::sha256(self::AUTH), Priv::aes128('wrongwrong'), timeout: 0.2, retries: 0)
            ->mibs()
            ->ifMib()
            ->ifNumber();
    }

    public function testAnUnknownUser(): void
    {
        $this->expectException(AuthenticationException::class);
        Client::v3(self::HOST, 'nobody', Auth::sha256(self::AUTH))->mibs()->ifMib()->ifNumber();
    }

    public function testASecurityLevelWhichIsTooLow(): void
    {
        $this->expectException(AuthenticationException::class);
        Client::v3(self::HOST, 'priv')->mibs()->ifMib()->ifNumber();
    }

    public function testAnInvalidPassphraseIsNotDisclosed(): void
    {
        try {
            Client::v3(self::HOST, 'auth', Auth::sha256('short'));
            self::fail('Expected an exception');
        } catch (SnmpException $e) {
            self::assertStringNotContainsString("'short'", (string) $e);
        }
    }

    public function testAnUnknownHost(): void
    {
        $this->expectException(SnmpException::class);
        $this->expectExceptionMessage('no-such-host.invalid');
        Client::v2c('no-such-host.invalid', 'public')->mibs()->ifMib()->ifNumber();
    }

    public function testTheApplicationsErrorHandlerIsNotCalledAndIsRestored(): void
    {
        $errors = [];
        $handler = function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;

            return true;
        };
        set_error_handler($handler);

        try {
            Client::v2c(self::HOST, 'public')->transport->get(['1.3.6.1.2.1.99.9.0']);
            $current = set_error_handler(null);
            restore_error_handler();
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $errors);
        self::assertSame($handler, $current);
    }
}
