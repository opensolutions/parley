<?php

declare(strict_types=1);

namespace Parley\Nagios;

use Parley\Exception\AuthenticationException;
use Parley\Exception\ParleyException;
use Parley\Exception\TimeoutException;
use Parley\Network\Device;

/**
 * The check_parley command: finds the check, its options and the device, and always has something for Nagios to show
 */
final readonly class Application
{
    /** In the order of the help */
    public const array CHECKS = [
        'problems' => Checks\Problems::class,
        'hardware' => Checks\Hardware::class,
        'cpu' => Checks\Cpu::class,
        'memory' => Checks\Memory::class,
        'disk' => Checks\Disk::class,
        'uptime' => Checks\Uptime::class,
        'ports' => Checks\Ports::class,
        'errors' => Checks\Errors::class,
        'traffic' => Checks\Traffic::class,
        'optics' => Checks\Optics::class,
        'lags' => Checks\Lags::class,
        'bgp' => Checks\Bgp::class,
        'routing' => Checks\Routing::class,
        'stack' => Checks\Stack::class,
        'mlag' => Checks\Mlag::class,
        'tables' => Checks\Tables::class,
        'config' => Checks\Config::class,
    ];

    /** Nagios gives up on a command after 60 seconds, and then it has nothing to show */
    private const string TIMEOUT = '50';

    /**
     * These are only for tests
     *
     * @param (\Closure(string, Credentials): Device)|null $connect
     * @param (\Closure(string): (list<string>|null))|null $lookup See AsNames
     */
    public function __construct(private ?\Closure $connect = null, private ?\Closure $lookup = null, private ?float $now = null)
    {
    }

    /**
     * @param list<string> $arguments Without the name of the command
     */
    public function run(array $arguments): Result
    {
        $name = array_shift($arguments);
        if ($name === null || in_array($name, ['--help', '-h', 'help'], true)) {
            return new Result(Status::Unknown, Help::all());
        }
        if (in_array($name, ['--version', '-V'], true)) {
            return new Result(Status::Unknown, 'check_parley, using Parley ' . self::version());
        }

        $isVerbose = in_array('--verbose', $arguments, true) || in_array('-v', $arguments, true);
        try {
            $class = self::CHECKS[$name] ?? throw new UsageException("There is no check called $name. There are: " . implode(', ', array_keys(self::CHECKS)));

            return $this->check($name, new $class(), $arguments);
        } catch (UsageException $e) {
            return new Result(Status::Unknown, 'UNKNOWN: ' . Text::clean($e->getMessage()) . "\nFor help: check_parley " . (isset(self::CHECKS[$name]) ? "$name " : '') . '--help');
        } catch (TimeoutException $e) {
            return self::failure($e, 'No answer. ' . $e->getMessage(), $isVerbose);
        } catch (AuthenticationException $e) {
            return self::failure($e, 'Access denied. ' . $e->getMessage(), $isVerbose);
        } catch (ParleyException | \RuntimeException | \InvalidArgumentException $e) {
            return self::failure($e, $e->getMessage(), $isVerbose);
        } catch (\Throwable $e) {
            // a mistake of ours, and so where it is matters
            return self::failure($e, $e::class . ": {$e->getMessage()} in " . basename($e->getFile()) . ":{$e->getLine()}", $isVerbose);
        }
    }

    /**
     * @return list<Option>
     */
    public static function options(): array
    {
        return [
            new Option('host', 'HOST', 'The name or address of the device', short: 'H'),
            ...Credentials::options(),
            new Option('no-critical', null, 'Nothing is worse than a warning'),
            new Option('state-dir', 'DIRECTORY', 'Where to keep what is needed until the next time. This is otherwise one in the system\'s temporary directory.'),
            new Option('timeout', 'SECONDS', 'Give up after this long', self::TIMEOUT, 't'),
            new Option('no-perfdata', null, 'Leave out the performance data, which is for graphs'),
            new Option('replay', 'PATH', 'Use a recording in place of a device'),
            new Option('verbose', null, 'Everything that was looked at, for when you are setting this up', short: 'v'),
            new Option('help', null, 'This', short: 'h'),
        ];
    }

    /**
     * @param list<string> $arguments
     */
    private function check(string $name, Check $check, array $arguments): Result
    {
        if (in_array('--help', $arguments, true) || in_array('-h', $arguments, true)) {
            return new Result(Status::Unknown, Help::check($name, $check));
        }

        $options = Options::parse($arguments, [...$check->options(), ...self::options()]);
        $replay = $options->get('replay');
        $host = $options->get('host') ?? ($replay === null ? throw new UsageException('There is no --host') : basename($replay));
        $this->limit($options->number('timeout') ?? (float) self::TIMEOUT);

        $device = match (true) {
            $replay !== null => Connector::replay($replay),
            $this->connect !== null => ($this->connect)($host, Credentials::find($options, $host)),
            default => Connector::connect($host, Credentials::find($options, $host)),
        };

        // only made if something needs it
        $state = null;
        $getState = function () use (&$state, $options): State {
            return $state ??= State::in($options->get('state-dir'));
        };

        $report = new Report();
        $check->run(new Context(
            $device,
            $options,
            $report,
            new AsNames($getState, $this->lookup),
            $host,
            $getState,
            // two services can have the same check but for different interfaces, and how we log in is not part of that
            "$name-$host-" . $options->fingerprint(['verbose', 'no-perfdata', 'timeout', 'no-critical', 'warning', 'critical', ...array_map(fn (Option $o) => $o->name, Credentials::options())]),
            $this->now ?? microtime(true),
        ));

        return $report->result(
            $options->has('verbose'),
            $options->has('no-critical') ? Status::Warning : Status::Critical,
            !$options->has('no-perfdata'),
        );
    }

    private static function failure(\Throwable $e, string $message, bool $isVerbose): Result
    {
        return new Result(Status::Unknown, 'UNKNOWN: ' . Text::clean($message) . ($isVerbose ? "\n" . $e::class . "\n{$e->getTraceAsString()}" : ''));
    }

    /** Most of Nagios's servers have pcntl, which the command line of PHP usually does. Without it there is only the limit on each request. */
    private function limit(float $seconds): void
    {
        if ($this->connect !== null || $seconds < 1 || !function_exists('pcntl_alarm')) {
            return;
        }

        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, fn () => throw new TimeoutException("It took more than $seconds seconds"));
        pcntl_alarm((int) ceil($seconds));
    }

    private static function version(): string
    {
        $version = class_exists(\Composer\InstalledVersions::class) && \Composer\InstalledVersions::isInstalled('opensolutions/parley')
            ? \Composer\InstalledVersions::getPrettyVersion('opensolutions/parley')
            : null;

        return $version ?? 'from git';
    }
}
