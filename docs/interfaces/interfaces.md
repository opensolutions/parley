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
| `kind` | What it really is. See [below](#kinds). |
| `type` | The number for the type that the device gives it, such as 6 for Ethernet |
| `adminStatus`, `operStatus` | Or use `isEnabled()` and `isUp()` |
| `lastChange` | When it last went up or down, to within a second or so and in PHP's default timezone |
| `speed` | In Mbps |
| `mtu` | |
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
collection, so you can chain them. There are also `first()`, `map()`, `pluck()`, `all()`, `isEmpty()` and `isNotEmpty()`.

In Laravel, `collect($switch->interfaces)` gives you one of its own collections.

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

These are totals since the device started counting. For a rate, ask twice and divide the difference by the time between, calling
`$client->device()` again to get the new values.

Traffic counters are 64 bit if the device has them. Otherwise they are 32 bit, which wraps in 34 seconds at 1 Gbps.

::: tip Very large counters are strings
PHP's integers only go to half of what a 64 bit counter can hold. Those above that are numeric strings, for use with `bcmath` or `gmp`.
:::
