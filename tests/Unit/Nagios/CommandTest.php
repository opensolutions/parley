<?php

declare(strict_types=1);

namespace Parley\Tests\Unit\Nagios;

use Parley\Nagios\Application;
use PHPUnit\Framework\TestCase;

/**
 * The command as Nagios runs it, and the definitions that we give for it
 */
final class CommandTest extends TestCase
{
    private const string DIRECTORY = __DIR__ . '/../../../nagios';
    private const string SWITCH = __DIR__ . '/../../fixtures/devices/juniper-ex4600.txt';

    public function testExitCodes(): void
    {
        $replay = '--replay=' . self::SWITCH;

        self::assertSame([0, "OK: FPC: EX4600-40F @ 0/*/* 25%, Routing Engine 0 25%\n"], self::execute(['cpu', $replay, '--no-perfdata']));
        self::assertSame([1, "WARNING: The disk / is 90.3% full\n"], self::execute(['disk', $replay, '--no-perfdata']));
        self::assertSame([2, "CRITICAL: The disk / is 90.3% full\n"], self::execute(['disk', $replay, '--no-perfdata', '-c', '90']));
        self::assertSame(3, self::execute(['mlag', $replay])[0]);
        self::assertSame(3, self::execute([])[0]);
    }

    /**
     * As it is from git, without Composer
     */
    public function testWithoutComposer(): void
    {
        $copy = sys_get_temp_dir() . '/parley-copy-' . bin2hex(random_bytes(6));
        mkdir("$copy/nagios", recursive: true);
        try {
            copy(self::DIRECTORY . '/check_parley', "$copy/nagios/check_parley");
            symlink((string) realpath(__DIR__ . '/../../../src'), "$copy/src");

            self::assertSame(
                [0, "OK: FPC: EX4600-40F @ 0/*/* 25%, Routing Engine 0 25%\n"],
                self::execute(['cpu', '--replay=' . realpath(self::SWITCH), '--no-perfdata'], file: "$copy/nagios/check_parley"),
            );
        } finally {
            unlink("$copy/nagios/check_parley");
            unlink("$copy/src");
            rmdir("$copy/nagios");
            rmdir($copy);
        }
    }

    public function testRunningOutOfMemoryStillSaysSomething(): void
    {
        [$code, $output] = self::execute(['problems', '--replay=' . self::SWITCH], ['-d', 'memory_limit=3M']);

        self::assertSame(3, $code);
        self::assertStringStartsWith('UNKNOWN: Allowed memory size', $output);
    }

    /**
     * Each of our services, as a shell would be given it, so that a mistake in an option or its quotes is found here
     */
    public function testDefinitions(): void
    {
        $commands = self::objects('commands.cfg')['command'];
        self::assertSame(['check_parley'], array_column($commands, 'command_name'));

        $groups = array_column(self::objects('hosts.cfg')['hostgroup'], 'hostgroup_name');
        $hosts = array_column(self::objects('hosts.cfg')['host'], 'host_name');
        $used = [];
        foreach (self::objects('services.cfg')['service'] as $service) {
            if (($service['register'] ?? '1') === '0') {
                continue;
            }
            self::assertTrue(in_array($service['hostgroup_name'] ?? null, $groups, true) || in_array($service['host_name'] ?? null, $hosts, true), $service['service_description']);

            [$command, $check, $options] = preg_split('/(?<!\\\\)!/', $service['check_command']) + [2 => ''];
            self::assertSame('check_parley', $command);
            self::assertArrayHasKey($check, Application::CHECKS);
            $used[] = $check;

            $line = strtr($commands[0]['command_line'], [
                '/opt/parley/nagios/check_parley' => escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::DIRECTORY . '/check_parley'),
                '$ARG1$' => $check,
                '$ARG2$' => strtr($options, ['$$' => '$', '\!' => '!']),
                '$HOSTADDRESS$' => '192.0.2.1',
                '$_HOSTPARLEY_PROFILE$' => 'default',
            ]);
            self::assertStringNotContainsString('$_', $line);

            $directory = sys_get_temp_dir() . '/parley-test-' . bin2hex(random_bytes(6));
            $output = (string) shell_exec("$line --replay=" . escapeshellarg(self::SWITCH) . " --state-dir=$directory");
            self::assertMatchesRegularExpression('/^(OK|WARNING|CRITICAL|UNKNOWN): /', $output);
            self::assertStringNotContainsString('For help: check_parley', $output, "$service[service_description] is not used properly: $output");

            array_map(unlink(...), glob("$directory/*") ?: []);
            is_dir($directory) && rmdir($directory);
        }

        // those which are not here are for only some devices, or are in place of these
        self::assertEqualsCanonicalizing(['problems', 'stack', 'mlag', 'tables', 'config'], array_values(array_diff(array_keys(Application::CHECKS), $used)));
    }

    /**
     * @return array<string, list<array<string, string>>> By type
     */
    private static function objects(string $file): array
    {
        $contents = (string) file_get_contents(self::DIRECTORY . "/$file");
        preg_match_all('/^define (\w+) \{\n(.*?)^\}/ms', $contents, $matches, PREG_SET_ORDER);

        $objects = [];
        foreach ($matches as [, $type, $body]) {
            preg_match_all('/^\s+(\S+)\s+(.+?)(?:\s+;.*)?$/m', $body, $m);
            $objects[$type][] = array_combine($m[1], $m[2]);
        }

        return $objects;
    }

    /**
     * @param list<string> $arguments
     * @param list<string> $php Options for PHP itself
     * @return array{int, string} The exit code and the output
     */
    private static function execute(array $arguments, array $php = [], string $file = self::DIRECTORY . '/check_parley'): array
    {
        $process = proc_open([PHP_BINARY, ...$php, $file, ...$arguments], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        $output = (string) stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }
}
