# Parley

Vendor and protocol independent access to switches, routers and other network devices, for PHP.

Parley gives you one consistent model of a device: its interfaces, LAGs, transceivers, VLANs, MAC addresses, neighbours, BGP sessions
and hardware health. You work with that, and Parley takes care of how each vendor and protocol provides it.

Parley supports SNMP, for any vendor, and Arista's eAPI. The model does not depend on either, so that others can be added: gNMI is
planned.

**This is in early development and the API will change.** It is the successor to
[OSS_SNMP](https://github.com/opensolutions/OSS_SNMP), which you should use for now.

```php
use Parley\Network\InterfaceKind;
use Parley\Snmp\Client;
use Parley\Snmp\Security\Auth;
use Parley\Snmp\Security\Priv;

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

foreach ($if->neighbours as $neighbour) {       // from LLDP and CDP
    echo "{$neighbour->name} {$neighbour->port}\n";
}
```

Arista's eAPI gives you the same thing:

```php
$switch = \Parley\Eapi\Client::https('192.0.2.1', username: 'nms', password: '...')->device();
```

Interfaces come as a collection with filters such as `physical()`, `lags()`, `ofKind()`, `up()`, `enabled()` and `filter()`.
You can loop over it, use it as an array by ifIndex, or give it to Laravel's `collect()`. MAC addresses, ARP, BGP sessions and problems
are collections too, with their own filters:

```php
$switch->macTable->forMac('001b.2c3d.4e5f')->first()?->interface;   // in any format
$switch->bgp?->sessions->down();
$switch->problems()->critical();
```

The switch itself has more:

```php
$switch->vlans[10]->name;                   // by VLAN ID. See also $if->untaggedVlan and $if->taggedVlans.
$switch->vlans[10]->tagged->pluck('name');

foreach ($switch->macTable as $entry) {      // or macTableFor(10), which is quicker. See also $if->macTable.
    echo "{$entry->macAddress} is on {$entry->interface?->name} in VLAN {$entry->vlan}\n";
}

$switch->health->temperatures;              // and fans, powerSupplies, processors and memory
$switch->health->alarms;                    // on the front of it
$switch->health->tables;                    // how full those in its chips are
$switch->health->disks;                     // and its filesystems
$switch->inventory->withSerialNumber('...');    // line cards, power supplies, transceivers, etc.

foreach ($switch->problems() as $problem) {     // failed hardware, bad light, LAGs with ports missing, BGP sessions down, etc.
    echo "{$problem->severity->value}: {$problem->description}\n";
}

$switch->spanningTree?->isRoot();
$switch->unattachedLagPorts;                // which should be in a LAG but are not
$switch->arpTable;                          // see also $if->ipAddresses

foreach ($switch->bgp->sessions ?? [] as $session) {
    echo "AS{$session->as} {$session->address}: {$session->state?->value}\n";
}

$switch->ospf?->neighbours->down();         // and $switch->isis?->adjacencies, and $switch->bfdSessions
$switch->virtualRouters->active();          // VRRP and HSRP
$switch->routeCount?->total;
$switch->stack?->members;                   // Virtual Chassis and StackWise. See also $switch->mlag.
```

To find a whole network, by asking each device for its neighbours:

```php
$network = Topology::discover($switch, fn (Neighbour $neighbour) => $neighbour->is(Capability::Bridge) && $neighbour->addresses !== []
    ? Client::v2c($neighbour->addresses[0], community: 'public')->device()
    : null);

foreach ($network->links as $link) {
    echo "{$link->from->device->name} {$link->from->name} - {$link->neighbour->name} {$link->neighbour->port}\n";
}
```

To check for a LAG use `isLag()`, rather than the kind, as on Extreme a LAG is also its first physical port.

`$if->type` is the number for the type that the device gives, such as 6 for Ethernet. As vendors do not agree on these, use the
kind unless you need the number itself.

This is the same for every vendor. Anything that the device does not have is `null`.

Everything is requested from the device when you first use it, and is then kept so that it all agrees. For new values, call
`device()` again.

Interfaces only count, so for how busy one is ask twice:

```php
$before = $client->device()->interface('ae1')->counters;    // which you can keep in a cache, or as JSON
sleep(60);
$rates = $client->device()->interface('ae1')->counters->since($before);

echo "{$rates?->inBps} bps in, {$rates?->outUtilisation}% out\n";
```

Everything in the MIBs that we support is also available, using the names from the MIBs:

```php
$client = Client::v2c('192.0.2.1', community: 'public');

echo $client->mibs()->ifMib()->ifEntry($if->ifIndex)->promiscuousMode ? 'yes' : 'no';
echo $client->engine()->boots;              // the SNMP agent itself

$client->set(['1.3.6.1.2.1.1.6.0' => 'Dublin']);        // the only thing here that changes a device
```

All exceptions extend `Parley\Exception\ParleyException`.

## Requirements

PHP 8.4, with its SNMP extension for SNMP or its curl extension for eAPI.

## Development

These are the layers:

- `Network` is the model: devices, interfaces, transceivers, etc. It knows nothing of SNMP. Another protocol would have its own
  namespace beside `Snmp`, implement `DeviceSource` and extend `NetworkInterface`.
- `Snmp\Discovery` implements those using SNMP. Anything specific to a vendor is here.
- `Eapi\Discovery` does the same using Arista's eAPI. The protocols do not use each other.
- `Snmp\Mib` is what is in the MIBs. The classes which say so are generated from MIB files by `tools/generate.php`.

`vagrant up` gives you a VM with the SNMP extension and an SNMP agent to query:

    vagrant ssh -c 'cd /vagrant && php examples/interfaces.php 127.0.0.1 public'

The unit tests need neither the extension nor a device. The integration tests query the VM's agent:

    composer install
    composer test
    vagrant ssh -c 'cd /vagrant && vendor/bin/phpunit --testsuite unit,integration'

To add a real device to the tests, with anything which identifies it removed:

    php tools/record.php arista-7280 -v2c -c <community> <host>
    php tools/record-eapi.php arista-7280 <host> <user>

## Licence

Copyright (c) 2026, Open Solutions.

This Source Code Form is subject to the terms of the Mozilla Public License, v. 2.0. If a copy of the MPL was not distributed with
this file, You can obtain one at https://mozilla.org/MPL/2.0/.

That is the licence of every file here. In short, you can use this in anything, open source or not. If you change these files and
distribute the result then you need to share those changes, but not the rest of your own code. The [licence](LICENSE) itself is what
counts.
