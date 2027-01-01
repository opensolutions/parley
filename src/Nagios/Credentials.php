<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * How to log in to a device. Each of these can be in a file, so that it is not in the list of processes that any user can see, or on the
 * command line, which is used first.
 *
 * The file has a section for each device, or for any number of them by name. [default] is for any others.
 */
final readonly class Credentials
{
    private const array PROTOCOLS = ['snmp', 'eapi'];
    private const array VERSIONS = ['1', '2c', '3'];
    private const array AUTH = ['md5', 'sha', 'sha256', 'sha512'];
    private const array PRIV = ['des', 'aes'];

    /**
     * @param array<string, string> $values By the name of an option
     */
    private function __construct(private array $values)
    {
    }

    /**
     * @return list<Option>
     */
    public static function options(): array
    {
        return [
            new Option('credentials', 'FILE', 'Where the community, passwords, etc. are. Any of the following can be in it too.'),
            new Option('profile', 'NAME', 'Which section of that file to use. This is otherwise the host, or default if that is not in it.'),
            new Option('protocol', 'NAME', 'snmp, or eapi for Arista. This is otherwise snmp.'),
            new Option('port', 'NUMBER', 'This is otherwise the usual one for the protocol'),
            new Option('snmp-version', 'VERSION', '1, 2c or 3. This is otherwise 3 if there is a user, or 2c.'),
            new Option('community', 'TEXT', 'For SNMP v1 and v2c', short: 'C'),
            new Option('user', 'NAME', 'For SNMP v3 and eAPI'),
            new Option('password', 'TEXT', 'For eAPI'),
            new Option('auth', 'NAME', 'For SNMP v3: md5, sha, sha256 or sha512. This is otherwise sha.'),
            new Option('auth-password', 'TEXT', 'For SNMP v3'),
            new Option('priv', 'NAME', 'For SNMP v3: aes or des. This is otherwise aes.'),
            new Option('priv-password', 'TEXT', 'For SNMP v3'),
            new Option('verify', 'VALUE', 'For eAPI: yes, no, or a file with the certificate of the authority which signed the device\'s. This is otherwise yes.'),
            new Option('request-timeout', 'SECONDS', 'How long to wait for each answer. This is otherwise 2 for SNMP, with two retries, and 20 for eAPI.'),
        ];
    }

    public static function find(Options $options, string $host): self
    {
        $names = array_values(array_diff(array_map(fn (Option $option) => $option->name, self::options()), ['credentials', 'profile']));

        $file = $options->get('credentials');
        $profile = $options->get('profile');
        if ($file === null && $profile !== null) {
            throw new UsageException('--profile needs --credentials');
        }

        $values = $file === null ? [] : self::fromFile($file, $profile, $host, $names);
        foreach ($names as $name) {
            $given = $options->get($name);
            if ($given !== null) {
                $values[$name] = $given;
            }
        }

        return new self($values);
    }

    public function get(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    public function require(string $name, string $why): string
    {
        return $this->get($name) ?? throw new UsageException("There is no $name, which $why needs. Use --$name, or put it in the file for --credentials.");
    }

    public function protocol(): string
    {
        return $this->oneOf('protocol', self::PROTOCOLS) ?? 'snmp';
    }

    public function snmpVersion(): string
    {
        return $this->oneOf('snmp-version', self::VERSIONS) ?? ($this->get('user') === null ? '2c' : '3');
    }

    public function auth(): string
    {
        return $this->oneOf('auth', self::AUTH) ?? 'sha';
    }

    public function priv(): string
    {
        return $this->oneOf('priv', self::PRIV) ?? 'aes';
    }

    public function port(int $default): int
    {
        $port = $this->get('port') ?? (string) $default;
        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new UsageException("$port is not a port");
        }

        return (int) $port;
    }

    public function requestTimeout(float $default): float
    {
        $timeout = $this->get('request-timeout') ?? (string) $default;
        if (!is_numeric($timeout) || $timeout <= 0) {
            throw new UsageException("$timeout is not a number of seconds");
        }

        return (float) $timeout;
    }

    /** As for the Client of eAPI */
    public function verify(): bool|string
    {
        $verify = $this->get('verify') ?? 'yes';

        return match (strtolower($verify)) {
            'yes' => true,
            'no' => false,
            default => is_file($verify) ? $verify : throw new UsageException("verify needs to be yes, no or a file, and there is no file $verify"),
        };
    }

    /**
     * @param list<string> $allowed
     */
    private function oneOf(string $name, array $allowed): ?string
    {
        $value = $this->get($name);
        $lower = strtolower($value ?? '');
        if ($value !== null && !in_array($lower, $allowed, true)) {
            throw new UsageException("$name cannot be $value. It can be: " . implode(', ', $allowed));
        }

        return $value === null ? null : $lower;
    }

    /**
     * @param list<string> $names What can be in it
     * @return array<string, string>
     */
    private static function fromFile(string $file, ?string $profile, string $host, array $names): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new UsageException("Cannot read $file. Check that it is there, and that the user which Nagios runs as can read it.");
        }
        if ((fileperms($file) & 0o007) !== 0) {
            throw new UsageException("Every user can read $file, which has passwords in it. Use: chmod o-rwx $file");
        }

        // as it is, so that a password can have anything in it
        $sections = @parse_ini_file($file, true, INI_SCANNER_RAW);
        if ($sections === false) {
            throw new UsageException("$file is not in the right format");
        }
        foreach ($sections as $section => $values) {
            if (!is_array($values)) {
                throw new UsageException("$section in $file needs to be in a section, such as [default]");
            }
            $unknown = array_diff(array_keys($values), $names);
            if ($unknown !== []) {
                throw new UsageException('There is no such thing as ' . implode(', ', $unknown) . " in [$section] of $file");
            }
        }

        if ($profile !== null && !isset($sections[$profile])) {
            throw new UsageException("There is no [$profile] in $file");
        }

        // PHP leaves single quotes around a value which has a double quote in it
        $values = array_map(
            fn (mixed $value) => preg_replace("/^'(.*)'$/s", '$1', (string) $value),
            $sections[$profile ?? $host] ?? $sections['default'] ?? [],
        );

        return array_filter($values, fn (string $value) => $value !== '');
    }
}
