<?php

/**
 * Generates the classes in src/Snmp/Mib from MIB files.
 *
 *     php tools/generate.php [directory of MIB files]
 *
 * The MIBs which net-snmp includes are used from the given directory. We keep the others in tools/.mibs, which is not in git
 * as they have their own copyright. To get them:
 *
 *     php tools/download-mibs.php
 *
 * This needs pysmi, which is only used to parse the MIBs:
 *
 *     python3 -m venv tools/.venv && tools/.venv/bin/pip install pysmi==2.0.1
 */

declare(strict_types=1);

use OpenSolutions\Parley\Tools\MibGenerator;

require __DIR__ . '/MibGenerator.php';

$mibDirectory = realpath($argv[1] ?? '/usr/share/snmp/mibs') ?: exit("No such directory: $argv[1]\n");
$mibs = require __DIR__ . '/mibs.php';

$json = sys_get_temp_dir() . '/opensolutions-parley-' . getmypid();
mkdir($json);

$process = proc_open([
    __DIR__ . '/.venv/bin/mibdump', '--quiet', '--rebuild', '--generate-mib-texts', '--destination-format=json',
    "--mib-source=file://$mibDirectory", '--mib-source=file://' . __DIR__ . '/.mibs',
    "--mib-searcher=$json", "--destination-directory=$json", ...array_map(fn ($key, $value) => is_array($value) ? $key : $value, array_keys($mibs), $mibs),
], [], $pipes);

if ($process === false || proc_close($process) !== 0) {
    exit("Could not parse the MIBs\n");
}

$modules = [];
foreach (glob("$json/*.json") as $file) {
    $modules[basename($file, '.json')] = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    unlink($file);
}
rmdir($json);

foreach (new MibGenerator($modules, dirname(__DIR__) . '/src/Snmp/Mib')->generate($mibs) as $line) {
    echo "$line\n";
}
