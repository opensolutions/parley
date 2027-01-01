# Interfaces

## One interface

<<< @/examples/interfaces.php#one{php}

<<< @/examples/interfaces.txt#one{txt}

Names can be either the short or the long one, such as `Gi0/1` or `GigabitEthernet0/1`. An ifIndex must be an integer: a string is
always a name.

| Property | |
|---|---|
| `ifIndex` | The device's number for it, which can change when the device restarts |
| `name` | xe-0/0/1 |
| `descr` | What the device calls it, which is often a longer version of the name |
| `alias` | **The description from the device's config** |
| `description` | What that says, if it is written in [a certain way](#descriptions) |
| `kind` | What it really is. See [below](#kinds). |
| `type` | The number for the type that the device gives it, such as 6 for Ethernet |
| `adminStatus`, `operStatus` | Or use `isEnabled()` and `isUp()` |
| `lastChange` | When it last went up or down, to within a second or so and in PHP's default timezone |
| `speed` | In Mbps |
| `mtu` | |
| `duplex` | `Duplex::Full` or `Duplex::Half` |
| `statusChanges` | How often it has gone up or down since the device started. Arista and MikroTik only, and MikroTik does not count when it goes up. |
| `queues` | See [below](#queues) |
| `errorDisabledReason` | See [below](#disabled-by-the-device) |
| `lag`, `lacp` | See [LAGs](/interfaces/lags) |
| `macAddress` | 00:1b:2c:3d:4e:5f |
| `media`, `transceiver` | See [transceivers](/hardware/transceivers) |
| `untaggedVlan`, `taggedVlans` | See [VLANs](/switching/vlans) |
| `macTable` | See [MAC addresses](/switching/mac-addresses) |
| `ipAddresses` | See [IP addresses](/routing/ip-addresses) |
| `neighbours` | See [neighbours](/network/neighbours) |

## Many interfaces

`$switch->interfaces` is a collection which you can filter, loop over, count, or use as an array by ifIndex:

<<< @/examples/interfaces.php#filter{php}

<<< @/examples/interfaces.txt#filter{txt}

The filters are `physical()`, `lags()`, `subinterfaces()`, `vlans()`, `ofKind()`, `up()`, `enabled()` and `filter()`. Each returns another
collection, so you can chain them. See [collections](/introduction/how-it-works#collections) for what else it has.

## Descriptions

Many networks write their descriptions in the way that LibreNMS and Observium use:

```txt
Core: router2 [10G] (By the east route) {CCT-1234}
```

`description` has each part of that. It is `null` if the alias does not start with a word and a colon.

| Property | | |
|---|---|---|
| `type` | `core` | Always in lower case. Usually `core`, `transit`, `peering` or `cust`, but it can be any word. |
| `name` | `router2` | |
| `speed` | `10G` | Or the kind of service |
| `note` | `By the east route` | |
| `circuit` | `CCT-1234` | |

So these are your transit ports which are down:

```php
$down = $switch->interfaces->physical()->enabled()
    ->filter(fn ($if) => $if->description?->type === 'transit' && !$if->isUp());
```

## Kinds

Vendors do not agree on what type their interfaces are: a VLAN can be any of four types, and Junos gives some subinterfaces the type
of a LAG. So `kind` is what the interface really is:

| `InterfaceKind::` | |
|---|---|
| `Physical` | A port that you can plug something in to |
| `Lag` | Also known as a port channel, bundle, trunk or aggregated Ethernet |
| `Subinterface` | Part of another interface, such as ae1.100 |
| `Vlan` | The device's own interface in a VLAN |
| `Loopback`, `Tunnel` | |
| `Internal` | An Ethernet interface within the device |
| `Other` | |

::: warning Use isLag() to check for a LAG
On Extreme, a LAG is also its first physical port, and so its kind is `Physical`. `isLag()`, `isKind(InterfaceKind::Lag)` and the `lags()`
filter all allow for this.
:::

## Subinterfaces

<<< @/examples/interfaces.php#units{php}

<<< @/examples/interfaces.txt#units{txt}

## Counters

Each of these has an `in` and an `out`, such as `inOctets` and `outOctets`:

`Octets`, `UnicastPackets`, `MulticastPackets`, `BroadcastPackets`, `Errors`, `Discards`

These are totals since the device started counting. For how busy an interface is, see [rates](/monitoring/rates).

Traffic counters are 64 bit if the device has them. Otherwise they are 32 bit, which wraps in 34 seconds at 1 Gbps.

::: tip Very large counters are strings
PHP's integers only go to half of what a 64 bit counter can hold. Those above that are numeric strings, for use with `bcmath` or `gmp`.
:::

## Errors

`inErrors` is how many packets were bad, and `errorDetail` is what was wrong with them:

<<< @/examples/port-errors.php#errors{php}

<<< @/examples/port-errors.txt#errors{txt}

| Property | | Usual cause |
|---|---|---|
| `fcs` | The wrong checksum | A cable, a connector or a transceiver |
| `symbol` | The signal was not valid | The same |
| `alignment` | Not a whole number of bytes | The same |
| `tooLong` | Over the maximum size | A different MTU at the other end |
| `lateCollisions` | | Half duplex at only one end |
| `internalIn`, `internalOut` | Any others | |

A few since the device started are normal. What matters is whether there are more than there were, so look again later.

## Queues

`outDiscards` is how many packets an interface has dropped, usually due to congestion. `queues` is which queue they were in, for Arista and
Juniper:

<<< @/examples/port-errors.php#queues{php}

<<< @/examples/port-errors.txt#queues{txt}

Each also has `packets` and `octets`, which are those sent, and `droppedOctets`. With Arista the `name` is `unicast` or `multicast`. With
Juniper it is the forwarding class.

## Disabled by the device

A switch can disable a port itself, such as for a loop. `errorDisabledReason` is why, in the vendor's own words, and is `null` if it has
not:

```php
if ($if->errorDisabledReason !== null) {
    echo "{$if->name} was disabled due to {$if->errorDisabledReason}\n";
}
```

This is only for Arista and Cisco, and we have not yet seen it on a real device with a port in this state.
