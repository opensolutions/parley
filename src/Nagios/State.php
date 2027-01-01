<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * Small files for what has to be kept until the next time, as each check is a process of its own
 */
final readonly class State
{
    private function __construct(private string $directory)
    {
    }

    /**
     * @param string|null $directory This otherwise uses the system's temporary directory, with a name for each user
     */
    public static function in(?string $directory): self
    {
        $user = self::user();
        $isOurs = $directory === null;
        $directory ??= sys_get_temp_dir() . "/parley-nagios-$user";

        if (!is_dir($directory) && !@mkdir($directory, 0o700, true) && !is_dir($directory)) {
            throw new \RuntimeException("Cannot make the directory $directory. Use --state-dir for another.");
        }
        // anyone can make one there, and then decide what is in it
        if ($isOurs && (is_link($directory) || fileowner($directory) !== $user || (fileperms($directory) & 0o022) !== 0)) {
            throw new \RuntimeException("$directory belongs to another user, or they can write to it. Use --state-dir for another.");
        }
        if (!is_writable($directory)) {
            throw new \RuntimeException("Cannot write to $directory");
        }

        return new self($directory);
    }

    /**
     * @return array<string, mixed>|null Null if there is none, or it cannot be read
     */
    public function read(string $name): ?array
    {
        $contents = @file_get_contents($this->file($name));
        $values = $contents === false ? null : json_decode($contents, true);

        return is_array($values) ? $values : null;
    }

    /**
     * @param array<string, mixed> $values
     */
    public function write(string $name, array $values): void
    {
        $file = $this->file($name);
        // so that another process never sees half of it
        $temporary = tempnam($this->directory, 'new');
        $json = json_encode($values, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
        if ($temporary === false || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $file)) {
            throw new \RuntimeException("Cannot write to $file");
        }
    }

    private function file(string $name): string
    {
        return "$this->directory/" . preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) . '.json';
    }

    private static function user(): int
    {
        if (function_exists('posix_geteuid')) {
            return posix_geteuid();
        }

        $file = (string) tempnam(sys_get_temp_dir(), 'parley');
        $user = (int) fileowner($file);
        unlink($file);

        return $user;
    }
}
