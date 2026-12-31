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
 * With Cisco, this also records each VLAN. To add just those to an existing recording:
 *
 *     php tools/record.php cisco --vlans -v2c -c public 192.0.2.1
 *
 * The original goes in recordings, which is not in git. The anonymised copy goes in tests/fixtures/devices.
 */

declare(strict_types=1);

use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VlanType;
use OpenSolutions\Parley\Snmp\Mib\CiscoVtpMib\VtpVlanState;
use OpenSolutions\Parley\Snmp\Mib\Snmpv2Mib;
use OpenSolutions\Parley\Snmp\Transport\ReplayTransport;
use OpenSolutions\Parley\Tools\Anonymiser;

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

/**
 * @param list<string> $options
 * @param list<string> $subtrees
 */
$walk = function (array $options, array $subtrees): ?string {
    $output = '';
    foreach ($subtrees as $oid) {
        echo "Walking .$oid\n";
        // some devices return things out of order, which -Cc allows
        $process = proc_open(['snmpwalk', '-m', '', '-Onx', '-Cc', ...$options, ".$oid"], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
        $output .= stream_get_contents($pipes[1]);
        if (proc_close($process) !== 0) {
            return null;
        }
    }

    return $output;
};

$options = array_slice($argv, 2);
$onlyVlans = ($options[0] ?? null) === '--vlans';
if ($onlyVlans) {
    array_shift($options);
}

if ($options !== [] && !$onlyVlans) {
    file_put_contents($original, $walk($options, Anonymiser::SUBTREES) ?? exit("snmpwalk failed\n"));
    chmod($original, 0600);
}

if ($options !== []) {
    $recorded = ReplayTransport::fromFile($original);
    array_map(unlink(...), glob(dirname($original) . "/$name@*.txt") ?: []);

    foreach (vlans($recorded) as $vlan) {
        echo "\nVLAN $vlan\n";
        $output = $walk(forVlan($options, $vlan), Anonymiser::VLAN_SUBTREES);
        if ($output === null) {
            echo "This did not answer, and so is left out\n"; // as it does not for one which is not in use
            continue;
        }
        file_put_contents($file = dirname($original) . "/$name@$vlan.txt", $output);
        chmod($file, 0600);
    }
}

$anonymiser = new Anonymiser();
$values = $anonymiser->anonymise(ReplayTransport::fromFile($original)->walk('1'));
if (!isset($values[Snmpv2Mib::OBJECTS['sysDescr'] . '.0'], $values[Snmpv2Mib::OBJECTS['sysName'] . '.0'])) {
    exit("The recording is incomplete: $original\n");
}
file_put_contents($anonymised, Anonymiser::format($values));

// with the same anonymiser, so that a MAC address is still the same one in all of them
array_map(unlink(...), glob(dirname($anonymised) . "/$name@*.txt") ?: []);
foreach (glob(dirname($original) . "/$name@*.txt") ?: [] as $file) {
    $vlan = $anonymiser->anonymise(ReplayTransport::fromFile($file)->walk('1'));
    file_put_contents(dirname($anonymised) . '/' . basename($file), Anonymiser::format($vlan));
    $values += $vlan;
}

if ($anonymiser->replaced !== []) {
    echo "\nThese words in the names of interfaces were replaced:\n\n    ", implode("\n    ", $anonymiser->replaced), "\n";
}

echo "\nThis is all of the text that was kept. Please check that none of it identifies you or your customers:\n\n";
foreach (array_keys($anonymiser->text) as $text) {
    echo "    $text\n";
}

$short = fn (string $path) => substr($path, strlen(dirname(__DIR__)) + 1);
echo "\n", count($values), " values are in {$short($anonymised)}\nThe original is in {$short($original)}, which is not in git\n";

/**
 * @return list<int> Those which are in use, if this is a Cisco with a copy of some MIBs for each
 */
function vlans(ReplayTransport $recording): array
{
    $client = new Client($recording);
    if (preg_match('/\bCisco (NX-OS|IOS(?! XR))/i', $client->device()->system->description ?? '') !== 1) {
        return [];
    }

    $vlans = [];
    foreach ($client->mibs()->ciscoVtpMib()->vtpVlanTable()->valid() as $row) {
        if ($row->type === VlanType::ethernet && $row->state === VtpVlanState::operational) {
            $vlans[] = $row->index;
        }
    }

    return $vlans;
}

/**
 * The same options but for one VLAN: with v3 this is a context, and otherwise another community
 *
 * @param list<string> $options
 * @return list<string>
 */
function forVlan(array $options, int $vlan): array
{
    foreach ($options as $i => $option) {
        if ($option === '-c' && isset($options[$i + 1])) {
            $options[$i + 1] .= "@$vlan";

            return $options;
        }
        if (preg_match('/^-c./', $option) === 1) {
            $options[$i] .= "@$vlan";

            return $options;
        }
    }

    return ['-n', "vlan-$vlan", ...$options];
}
