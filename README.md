# opensolutions/snmp

A PHP SNMP library for people who HATE SNMP, MIBs and OIDs!

**This is in early development and the API will change.** It is the successor to
[OSS_SNMP](https://github.com/opensolutions/OSS_SNMP), which you should use for now.

```php
use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Security\Auth;
use OpenSolutions\Snmp\Security\Priv;

$router01 = Client::v2c('192.0.2.1', community: 'public');
$router01 = Client::v3('192.0.2.1', user: 'nms', auth: Auth::sha256('...'), priv: Priv::aes128('...'));

echo $router01->system()->name;
echo $router01->system()->uptime?->seconds;
echo $router01->engine()->boots;

foreach ($router01->interfaces() as $if) {
    echo "{$if->name} is {$if->operStatus?->name}\n";
}

echo $router01->interface(12)->alias;

foreach ($router01->lags() as $lag) {
    echo "{$lag->interface->name}: ", implode(', ', array_map(fn ($if) => $if->name, $lag->members)), "\n";
}

echo $router01->media(12)?->type;       // 10GBASE-LR
```

`system()` and `engine()` fetch all of their values in one request. `interfaces()` requests each column, for all rows, when you
first use it. Call them again for new values. Anything that the device does not have is `null`.

Everything else in the MIBs that we support is also available, using the names from the MIBs:

```php
echo $router01->mibs()->snmpv2Mib()->snmpInPkts();
```

All exceptions extend `OpenSolutions\Snmp\Exception\SnmpException`.

## Requirements

PHP 8.4 and its SNMP extension.

## Development

The classes in `src/Mib` which say so are generated from MIB files by `tools/generate.php`.

`vagrant up` gives you a VM with the SNMP extension and an SNMP agent to query:

    vagrant ssh -c 'cd /vagrant && php examples/interfaces.php 127.0.0.1 public'

The unit tests need neither the extension nor a device. The integration tests query the VM's agent:

    composer install
    composer test
    vagrant ssh -c 'cd /vagrant && vendor/bin/phpunit --testsuite unit,integration'

To add a real device to the tests, with anything which identifies it removed:

    php tools/record.php arista-7280 -v2c -c <community> <host>
