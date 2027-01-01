# Contributing

## Adding a device

A recording of a real device is the most useful thing that you can give us. From a copy of the repository, with `snmpwalk` installed:

```sh
composer install
php tools/record.php arista-7280 -v2c -c <community> <host>
```

This only reads from the device. It leaves two files:

- `recordings/arista-7280.txt` is the original. Git ignores this, and it should stay with you.
- `tests/fixtures/devices/arista-7280.txt` is the anonymised copy.

With Cisco, there is also a file for each VLAN in both, such as `cisco@10.txt`, as that is how Cisco has MAC addresses and spanning tree.
To add just those to a recording that you already have:

```sh
php tools/record.php cisco --vlans -v2c -c <community> <host>
```

For an Arista you can also record [their API](/introduction/arista-eapi). It asks for the password:

```sh
php tools/record-eapi.php arista-7280 <host> <user>
```

That has a directory for each device, in `recordings/eapi` and `tests/fixtures/eapi`. Add `--insecure` if the switch only has its own
certificate.

In the copy:

| | |
|---|---|
| **Replaced** | Host names, descriptions, the names of VLANs and neighbours, MAC addresses and serial numbers |
| **Set to zero** | Traffic |
| **Left out** | IP addresses, BGP and other routing protocols, and anything else that we do not know to be safe |
| **Kept** | Models, versions, VLAN IDs, hardware health, light levels, and which port each MAC address and neighbour is on |

It then lists all of the text that it kept. **Please read that** before you share the copy, as only you can recognise your
customers' names.

If you can, also tell us what the CLI says about its LAGs, VLANs, neighbours and light levels, so that we can compare them.

## Adding a vendor

`src/Snmp/Discovery` is the only place for anything specific to a vendor:

| | |
|---|---|
| `Platforms` | Recognises devices from their description or object ID |
| `HealthReport` | Temperatures, fans, power supplies, processors, memory, disks, alarms and hardware tables |
| `Inventory` | Its parts and their serial numbers |
| `Stacks`, `Mlags` | Virtual Chassis and StackWise, and vPC |
| `PortDetails` | Errors, duplex and ports that the device has disabled |
| `Queues` | What each queue of an interface has sent and dropped |
| `ConfigChanges` | When the config was last changed |
| `SensorTransceivers`, `JuniperTransceivers`, etc. | Light levels |
| `MediaType` | The vendors' own types of transceiver |
| `Lags` | LAGs, for those which do not use either of the standard ways, and LACP |
| `Vlans`, `MacTable`, `SpanningTrees` | Switching |
| `IpAddresses`, `BgpSessions` | Routing |
| `RoutingProtocols`, `VirtualRouters` | OSPF, IS-IS, BFD and route counts, and then VRRP and HSRP |
| `Neighbours` | LLDP and CDP |

Only ask for a vendor's own tables on that vendor's devices, so that others are not slowed down.

## Adding a Nagios check

Each is a class in `src/Nagios/Checks`, which says what its options are and adds what it finds to a report. Add it to the list in
`Application`, and it is then in the help too. Anything which could be useful elsewhere belongs in the model, and not in the check.

## Adding a MIB

The classes in `src/Snmp/Mib` which say so are generated, so do not edit them. To add one:

1. If it does not come with net-snmp, add it to `tools/download-mibs.php`, along with any that it imports.
2. Add it to `tools/mibs.php`. For a large one, list just the tables that are useful.
3. Generate the classes:

```sh
python3 -m venv tools/.venv && tools/.venv/bin/pip install pysmi==2.0.1
php tools/download-mibs.php
php tools/generate.php
```

Three of Arista's and one of Juniper's have to be downloaded by hand first: `tools/download-mibs.php` says which, and where from.

The MIBs themselves are not in the repository, as they have their own copyright.

## How it fits together

These are the parts. Each protocol uses the model, and none of them use each other:

| | |
|---|---|
| `Network` | The model: devices, interfaces, transceivers, etc. It knows nothing of any protocol. |
| `Snmp\Discovery` | Fills in that model using SNMP |
| `Snmp\Mib` | What is in the MIBs |
| `Eapi\Discovery` | Fills in that model using Arista's eAPI |
| `Nagios` | The command for Nagios. It uses all of these, and none of them use it. |

Another protocol would implement `DeviceSource` and extend `NetworkInterface`.

## Running the tests

```sh
composer test
```

That needs neither a device nor the SNMP extension. The integration tests need an SNMP agent, which the VM has:

```sh
vagrant up
vagrant ssh -c 'cd /vagrant && vendor/bin/phpunit --testsuite unit,integration'
```

To try something against that agent:

```sh
vagrant ssh -c 'cd /vagrant && php examples/interfaces.php 127.0.0.1 public'
```

## Changing this site

It is in `docs`, and uses [VitePress](https://vitepress.dev):

```sh
cd docs
npm ci
npm run dev
```

The examples with output are in `docs/examples`. The tests run each of them against a recording and check that the output is what the
page says. As our recordings have no IP addresses or BGP, some use the small, made up network in `docs/examples/network`.
