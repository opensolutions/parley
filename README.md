# Parley

[![Tests](https://github.com/opensolutions/parley/actions/workflows/tests.yml/badge.svg)](https://github.com/opensolutions/parley/actions/workflows/tests.yml)
[![Packagist](https://img.shields.io/packagist/v/opensolutions/parley)](https://packagist.org/packages/opensolutions/parley)

**One model for every network device, for PHP.** Ask a switch or router for its LAGs, light levels, MAC addresses or BGP sessions in the
same way, whoever made it and however you reach it.

```php
$switch = Client::v2c('192.0.2.1', community: 'public')->device();

echo "{$switch->platform->vendor} {$switch->platform->model}\n";        // Juniper Networks EX4600-40F

// what is wrong with it?
foreach ($switch->problems() as $problem) {
    echo "{$problem->description}\n";                                   // xe-0/0/23: light received is -0.59 dBm
}

// what is in this LAG, and what is at the other end?
foreach ($switch->interface('ae1')->members as $port) {
    echo "{$port->name}: {$port->media?->type}\n";                      // et-0/0/26: 40GBASE-SR4
    echo "{$port->neighbours[0]?->name}\n";                             // core1
}

// where is this plugged in?
echo $switch->macTable->forMac('0200.0000.0053')->first()?->interface?->name;
```

Every vendor puts these somewhere different, in different units and with different quirks. Parley knows where, and you do not have to.

## Documentation

**[opensolutions.github.io/parley](https://opensolutions.github.io/parley/)** has everything, with examples. Some places to start:

| | |
|---|---|
| [Getting started](https://opensolutions.github.io/parley/introduction/getting-started) | Installing, and connecting with SNMP v2c or v3 |
| [What is wrong](https://opensolutions.github.io/parley/monitoring/problems) | Failed hardware, bad light, broken LAGs, BGP sessions which are down, full disks and more, in one list |
| [Nagios checks](https://opensolutions.github.io/parley/nagios/getting-started) | A ready made command for Nagios and Icinga, for any of the vendors below |
| [MAC addresses](https://opensolutions.github.io/parley/switching/mac-addresses) | Find which port of which switch something is plugged in to |
| [Transceivers](https://opensolutions.github.io/parley/hardware/transceivers) | Light levels, and whether they are within their limits |
| [Network discovery](https://opensolutions.github.io/parley/network/topology) | Map a whole network, starting from one switch |
| [BGP](https://opensolutions.github.io/parley/routing/bgp) | Sessions, prefixes and limits. Also [OSPF, IS-IS and BFD](https://opensolutions.github.io/parley/routing/ospf-isis-bfd). |
| [Using the MIBs](https://opensolutions.github.io/parley/advanced/mibs) | For anything else, with types and enums that your editor can complete |

## Installing

```sh
composer require opensolutions/parley
```

You need PHP 8.4 or later, with its `snmp` extension for SNMP or its `curl` extension for Arista's eAPI.

## What it works with

- **Tested with recordings of real devices:** Arista, Cisco IOS, Extreme, Juniper and MikroTik.
- **Written from the vendors' MIBs, and public recordings:** Huawei and Nokia SR OS.
- **Anything else with SNMP** has what is in the standard MIBs, which includes interfaces, VLANs, MAC addresses and LLDP.

Arista also works over its own API, eAPI, and gives you the same thing. gNMI is planned. See
[what each vendor supports](https://opensolutions.github.io/parley/reference/vendors).

## Is it ready to use?

Yes, but the API can still change until 1.0. That only happens in a new minor version, such as 0.3, which Composer does not move you to unless
you ask.

Parley is the successor to [OSS_SNMP](https://github.com/opensolutions/OSS_SNMP), and there is a
[guide to moving](https://opensolutions.github.io/parley/reference/moving-from-oss-snmp).

## Contributing

The best way to help is with a recording of a device that we do not have. There is a script which makes one and takes out anything that
identifies you. See [contributing](https://opensolutions.github.io/parley/reference/contributing), which also has how to run the tests and add
a vendor.

## Licence

[Mozilla Public License 2.0](LICENSE). In short, you can use this in anything, open source or not. If you change these files and distribute the
result then you need to share those changes, but not the rest of your own code.
