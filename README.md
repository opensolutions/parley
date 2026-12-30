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

foreach ($router01->ifMib()->interfaces() as $if) {
    echo "{$if->name} is {$if->operStatus?->name}\n";
}

echo $router01->ifMib()->interface(12)->alias;
```

Columns are requested from the device, for all rows, when you first use them. Call `interfaces()` again for new values.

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
