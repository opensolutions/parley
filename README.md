# opensolutions/snmp

A PHP SNMP library for people who HATE SNMP, MIBs and OIDs!

**This is in early development and the API will change.** It is the successor to
[OSS_SNMP](https://github.com/opensolutions/OSS_SNMP), which you should use for now.

```php
use OpenSolutions\Snmp\Client;
use OpenSolutions\Snmp\Network\InterfaceKind;
use OpenSolutions\Snmp\Security\Auth;
use OpenSolutions\Snmp\Security\Priv;

$switch = Client::v2c('192.0.2.1', community: 'public')->device();
$switch = Client::v3('192.0.2.1', user: 'nms', auth: Auth::sha256('...'), priv: Priv::aes128('...'))->device();

echo $switch->name;
echo $switch->system->uptime;               // in seconds

$switch->platform->vendor;                  // Juniper Networks
$switch->platform->model;                   // EX4600-40F
$switch->platform->os;                      // JUNOS
$switch->platform->osVersion;               // 20.4R3.8. See also osDate and serialNumber.

foreach ($switch->interfaces->physical()->up() as $if) {
    echo "{$if->name}: {$if->alias}\n";
}

$if = $switch->interface('et-0/0/26');      // or by ifIndex. See also findInterface().

$if->isUp();                                // or see $if->operStatus
$if->lastChange?->format('Y-m-d H:i');      // when it last went up or down
$if->kind === InterfaceKind::Physical;      // or $if->isPhysical()
$if->lag?->name;                            // ae1
$if->media?->type;                          // 40GBASE-SR4

foreach ($if->transceiver->lanes ?? [] as $lane) {
    echo "{$lane->rxPower} is {$lane->rxPower?->status?->value}\n";     // -2.68 dBm is ok
}

$switch->interface('ae1')->members->pluck('name');      // ['et-0/0/26', 'et-0/0/27']
```

Interfaces come as a collection with filters such as `physical()`, `lags()`, `ofKind()`, `up()`, `enabled()` and `filter()`.
You can loop over it, use it as an array by ifIndex, or give it to Laravel's `collect()`.

To check for a LAG use `isLag()`, rather than the kind, as on Extreme a LAG is also its first physical port.

This is the same for every vendor. Anything that the device does not have is `null`.

Everything is requested from the device when you first use it, and is then kept so that it all agrees. For new values, call
`device()` again.

Everything in the MIBs that we support is also available, using the names from the MIBs:

```php
$client = Client::v2c('192.0.2.1', community: 'public');

echo $client->mibs()->ifMib()->ifEntry($if->ifIndex)->type?->name;
echo $client->engine()->boots;              // the SNMP agent itself
```

All exceptions extend `OpenSolutions\Snmp\Exception\SnmpException`.

## Requirements

PHP 8.4 and its SNMP extension.

## Development

There are three layers, each of which only uses those below it:

- `Network` is the model: devices, interfaces, transceivers, etc. It knows nothing of SNMP. Another protocol would implement
  `DeviceSource` and extend `NetworkInterface`.
- `Discovery` implements those using SNMP. Anything specific to a vendor is here.
- `Mib` is what is in the MIBs. The classes which say so are generated from MIB files by `tools/generate.php`.

`vagrant up` gives you a VM with the SNMP extension and an SNMP agent to query:

    vagrant ssh -c 'cd /vagrant && php examples/interfaces.php 127.0.0.1 public'

The unit tests need neither the extension nor a device. The integration tests query the VM's agent:

    composer install
    composer test
    vagrant ssh -c 'cd /vagrant && vendor/bin/phpunit --testsuite unit,integration'

To add a real device to the tests, with anything which identifies it removed:

    php tools/record.php arista-7280 -v2c -c <community> <host>
