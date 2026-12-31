<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Transport;

use OpenSolutions\Parley\Eapi\Exception\CommandException;
use OpenSolutions\Parley\Eapi\Exception\EapiException;

/**
 * Recorded output rather than a real device: a directory with a file for each command, with - for anything which is not a letter or
 * number. For example, show-version.json is the output of: show version | json
 */
final readonly class ReplayTransport implements Transport
{
    public function __construct(private string $directory)
    {
        if (!is_dir($directory)) {
            throw new EapiException("There is no directory $directory");
        }
    }

    public function run(string $command): array
    {
        $file = "$this->directory/" . self::fileName($command);
        $output = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        // the output of a command that failed is not JSON
        return is_array($output) ? $output : throw new CommandException("There is no recording of: $command");
    }

    public static function fileName(string $command): string
    {
        return preg_replace('/[^a-z0-9]+/', '-', strtolower($command)) . '.json';
    }
}
