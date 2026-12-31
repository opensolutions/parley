<?php

/**
 * Records a device for use as a test, without anything which identifies it. This only reads from the device.
 *
 *     php tools/record.php <name for the recording> <any options for snmpwalk> <host>
 *
 *     php tools/record.php arista-7280 -v2c -c public 192.0.2.1
 *     php tools/record.php arista-7280 -v3 -l authPriv -u nms -a SHA -A ... -x AES -X ... 192.0.2.1
 *
 * To anonymise an existing original again, just give its name:
 *
 *     php tools/record.php arista-7280
 *
 * The original goes in recordings, which is not in git. The anonymised copy goes in tests/fixtures/devices.
 */

declare(strict_types=1);

use OpenSolutions\Snmp\Mib\Snmpv2Mib;
use OpenSolutions\Snmp\Tools\Anonymiser;
use OpenSolutions\Snmp\Transport\ReplayTransport;

require __DIR__ . '/../vendor/autoload.php';

if ($argc < 2 || preg_match('/^[a-z0-9][a-z0-9.-]*$/', $argv[1]) !== 1) {
    exit("Usage: php {$argv[0]} <name, in lower case> [<options for snmpwalk> <host>]\n");
}

$name = $argv[1];
$original = dirname(__DIR__) . "/recordings/$name.txt";
$anonymised = dirname(__DIR__) . "/tests/fixtures/devices/$name.txt";

foreach ([$original, $anonymised] as $file) {
    is_dir(dirname($file)) || mkdir(dirname($file), recursive: true);
}

if ($argc > 2) {
    $output = '';

    foreach (Anonymiser::SUBTREES as $oid) {
        echo "Walking .$oid\n";
        // some devices return things out of order, which -Cc allows
        $process = proc_open(['snmpwalk', '-m', '', '-Onx', '-Cc', ...array_slice($argv, 2), ".$oid"], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
        $output .= stream_get_contents($pipes[1]);
        if (proc_close($process) !== 0) {
            exit("snmpwalk failed\n");
        }
    }

    file_put_contents($original, $output);
    chmod($original, 0600);
}

$anonymiser = new Anonymiser();
$values = $anonymiser->anonymise(ReplayTransport::fromFile($original)->walk('1'));
if (!isset($values[Snmpv2Mib::OBJECTS['sysDescr'] . '.0'], $values[Snmpv2Mib::OBJECTS['sysName'] . '.0'])) {
    exit("The recording is incomplete: $original\n");
}
file_put_contents($anonymised, Anonymiser::format($values));

if ($anonymiser->replaced !== []) {
    echo "\nThese words in the names of interfaces were replaced:\n\n    ", implode("\n    ", $anonymiser->replaced), "\n";
}

echo "\nThis is all of the text that was kept. Please check that none of it identifies you or your customers:\n\n";
foreach (array_keys($anonymiser->text) as $text) {
    echo "    $text\n";
}

$short = fn (string $path) => substr($path, strlen(dirname(__DIR__)) + 1);
echo "\n", count($values), " values are in {$short($anonymised)}\nThe original is in {$short($original)}, which is not in git\n";
