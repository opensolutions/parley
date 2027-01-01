<?php

/**
 * Records an Arista device using its API for use as a test, without anything which identifies it. This only runs show commands.
 *
 *     php tools/record-eapi.php <name for the recording> <host> <user> [<file with a certificate, or --insecure>]
 *
 *     php tools/record-eapi.php arista-7280cr3a 192.0.2.1 nms --insecure
 *
 * It asks for the password. To anonymise an existing original again, just give its name:
 *
 *     php tools/record-eapi.php arista-7280cr3a
 *
 * The original goes in recordings/eapi, which is not in git. The anonymised copy goes in tests/fixtures/eapi.
 */

declare(strict_types=1);

use Parley\Eapi\Client;
use Parley\Eapi\Discovery\Commands;
use Parley\Eapi\Exception\CommandException;
use Parley\Eapi\Transport\ReplayTransport;
use Parley\Exception\ParleyException;
use Parley\Tools\EapiAnonymiser;

require __DIR__ . '/../vendor/autoload.php';

if (!in_array($argc, [2, 4, 5], true) || preg_match('/^[a-z0-9][a-z0-9.-]*$/', $argv[1]) !== 1) {
    exit("Usage: php {$argv[0]} <name, in lower case> [<host> <user> [<certificate file> | --insecure]]\n");
}

$original = dirname(__DIR__) . "/recordings/eapi/$argv[1]";
$anonymised = dirname(__DIR__) . "/tests/fixtures/eapi/$argv[1]";

if ($argc > 2) {
    echo "Password for $argv[3]: ";
    shell_exec('stty -echo');
    $password = rtrim((string) fgets(STDIN), "\r\n");
    shell_exec('stty echo');
    echo "\n";

    $client = Client::https($argv[2], $argv[3], $password, timeout: 60, verify: match ($argv[4] ?? null) {
        null => true,
        '--insecure' => false,
        default => $argv[4],
    });

    is_dir($original) || mkdir($original, 0700, true);
    foreach (Commands::ALL as $command) {
        try {
            $output = $client->show($command);
            file_put_contents($file = "$original/" . ReplayTransport::fileName($command), json_encode($output, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            chmod($file, 0600);
            echo "$command\n";
        } catch (CommandException $e) {
            echo "$command: left out, as the device said: {$e->getMessage()}\n";
        } catch (ParleyException $e) {
            // if the first does not work then none will
            if ($command === Commands::ALL[0]) {
                exit("{$e->getMessage()}\n");
            }
            echo "$command: LEFT OUT: ", $e::class, ": {$e->getMessage()}\n";
        }
    }
}

is_dir($original) || exit("There is no recording in $original\n");
is_dir($anonymised) || mkdir($anonymised, recursive: true);

$anonymiser = new EapiAnonymiser();
foreach (Commands::ALL as $command) {
    $name = ReplayTransport::fileName($command);
    $output = is_file("$original/$name") ? json_decode((string) file_get_contents("$original/$name"), true) : null;
    $safe = is_array($output) ? $anonymiser->anonymise($command, $output) : null;
    if ($safe !== null) {
        file_put_contents("$anonymised/$name", json_encode($safe, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . "\n");
    }
}

echo "\nThis is all of the text that was kept. Please check that none of it identifies you or your customers:\n\n";
echo '    ', implode("\n    ", array_keys($anonymiser->text)), "\n\n";
echo "The anonymised copy is in tests/fixtures/eapi/$argv[1]\n";
