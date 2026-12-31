<?php

/**
 * These are not run by the unit tests, as they need the SNMP extension. See DocsTest in the integration tests.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

// #region v2c
use OpenSolutions\Parley\Snmp\Client;

$client = Client::v2c('192.0.2.1', community: 'public');
$switch = $client->device();
// #endregion v2c

// #region v3
use OpenSolutions\Parley\Snmp\Security\Auth;
use OpenSolutions\Parley\Snmp\Security\Priv;

$client = Client::v3(
    '192.0.2.1',
    user: 'nms',
    auth: Auth::sha256('a long passphrase'),
    priv: Priv::aes128('another passphrase'),
);
$switch = $client->device();
// #endregion v3

// #region options
$client = Client::v2c(
    '2001:db8::1',
    community: 'public',
    port: 1161,
    timeout: 2.5,
    retries: 1,
);
// #endregion options
