# MAC addresses

A switch learns which port each MAC address is on. That makes this the way to find out where something is plugged in, and who is on a
port.

It is also where vendors differ the most: there are two standard MIBs, which each use in their own way, and some have their own. You do
not need to know which.

## All of them

<<< @/examples/mac-addresses.php#all{php}

<<< @/examples/mac-addresses.txt#all{txt}

| Property | |
|---|---|
| `macAddress` | Always like 00:1b:2c:3d:4e:5f, in lower case |
| `interface` | The [interface](/interfaces/interfaces) itself, and so `$entry->interface?->alias` is its description. For a port in a LAG, this is the LAG. |
| `vlan` | The VLAN ID. `null` if the device [does not say](#if-the-vlan-is-null). |
| `isStatic` | Whether it is from the device's config, rather than learned |

The device's own addresses are not included.

The same address can be there more than once, as it can be in more than one VLAN.

## Just one VLAN, or one port

<<< @/examples/mac-addresses.php#narrower{php}

<<< @/examples/mac-addresses.txt#narrower{txt}

::: tip Use macTableFor() if you can
The whole table can have tens of thousands of addresses and take a long time. Most devices can be asked for just one VLAN, so
`macTableFor()` is much quicker. An interface's `macTable` is not: that has to get all of them and then pick out its own.
:::

The addresses of a port which is in a LAG are those of the whole LAG, as nothing says which member they came in on.

These are all [collections](/introduction/how-it-works#collections), with these filters:

| Filter | |
|---|---|
| `forMac()` | One address, [in any format](#other-formats). It can be in more than one VLAN. |
| `onVlan()` | Any of these VLANs. This leaves out those [without one](#if-the-vlan-is-null), unlike `macTableFor()`. |
| `onInterface()` | The same as the interface's own `macTable` |
| `dynamic()` | Those which were learned |

A filter works on what we already have. So `$switch->macTable->onVlan(10)` gets the whole table first, and `macTableFor(10)` may not need
to.

## Find where something is plugged in

In a network of several switches, **every one of them knows the address**, but most only know that it is somewhere beyond another
switch. The one that you want has it on a port with no switch at the other end. [Neighbours](/network/neighbours) tell us which
those are:

<<< @/examples/mac-addresses.php#find{php}

<<< @/examples/mac-addresses.txt#find{txt}

`$switches` can be any list of devices, such as `$network->devices` from [network discovery](/network/topology).

This depends on your switches using LLDP or CDP with each other. If a port has a switch which does not, that is as close as this can
get.

To look for something by its IP address, first get its MAC address from the [ARP table](/routing/ip-addresses#arp) of a router.

## Who is on each port

Use the same check to skip the ports between switches, and you have a list of customers and their addresses:

<<< @/examples/mac-addresses.php#several{php}

<<< @/examples/mac-addresses.txt#several{txt}

At an internet exchange, where each customer should only have one address, more than one is worth looking at.

## Other formats

People and vendors write these in many ways. `forMac()` takes any of them, such as `00-1B-2C-3D-4E-5F`, `001b.2c3d.4e5f` or
`001b2c3d4e5f`. It throws an `InvalidArgumentException` for anything that is not a MAC address.

What you get is always like `00:1b:2c:3d:4e:5f`.

## If something is missing

**Addresses are forgotten**, usually after five minutes, if nothing is heard from them. A device that is there but quiet may not be in
the table.

### If the VLAN is null

Some devices, such as Extreme with EXOS 22.6 and older Brocade, have a table without VLANs. If the port is only in one VLAN then we use that.
Otherwise it is `null`. This is also so if VLANs share a table.

As we cannot rule them out, `macTableFor()` includes these if the port is in the VLAN that you asked for.

### Cisco

Cisco IOS and IOS-XE have a separate copy of the table for each VLAN, and so it takes a number of requests to get all of them. With SNMP
v1 and v2c, this needs nothing from you. We add the VLAN to the community, as in `public@10`, which is how Cisco does it.

With **v3**, the switch has to allow it:

```
snmp-server group nms v3 priv context vlan- match prefix
```

Many do not answer at all for a VLAN which does not exist, and so `macTableFor()` can throw a
[`TimeoutException`](/introduction/errors). For all VLANs, we skip those that do not answer, and only throw if none of them do.

### Nokia SR OS

These are of its services (VPLS). Those which are on another router are not included, as they do not have a port on this one.

## Moving from update-l2database

If you know IXP Manager's `update-l2database.pl`, this covers the same devices and the same quirks of each, which is where much of it was
learned.
