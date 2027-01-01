# How it works

## Client and Device

There are two objects to know about:

- a **`Client`** is a connection: an address, and how to log in to it. Each protocol has its own: SNMP, and
  [Arista's eAPI](/introduction/arista-eapi).
- a **`Device`**, from `$client->device()`, is what is there: its interfaces, VLANs, fans, etc. It is the same for any protocol.

Nearly everything in this guide is about the device. In the examples, that is `$switch` or `$router`.

## Four rules

**Nothing is requested until you use it.** Connecting does not send anything, and so a wrong address only shows when you first ask
for something. See [errors and timeouts](/introduction/errors).

**Everything is only requested once**, so that what you see all agrees. To get new values, call `$client->device()` again.

**Anything that the device does not have is `null`**, or an empty list. That is also so if it does not say, or if we do not know how to
ask it. It is worth using `?->` when you read values.

**It is the same for every vendor.** There are a few differences that we cannot hide, and [vendors](/reference/vendors) has those.

## Collections

What there can be a lot of comes as a collection: [interfaces](/interfaces/interfaces#many-interfaces),
[MAC addresses](/switching/mac-addresses), [ARP](/routing/ip-addresses#arp), [BGP sessions](/routing/bgp#finding-a-session),
[OSPF, IS-IS and BFD](/routing/ospf-isis-bfd), [VRRP](/routing/vrrp), [inventory](/hardware/inventory) and [problems](/monitoring/problems). You can loop over one, `count()` it, or use it as an array. Each has its own filters, which return another
collection and so can be chained:

```php
$switch->interfaces->physical()->up()->pluck('name');
$switch->macTable->forMac('001b.2c3d.4e5f')->first()?->interface;
$router->bgp?->sessions->ipv6()->down();
```

| All of them have | |
|---|---|
| `filter()` | Those that your own function returns true for |
| `first()` | The first, or the first that your function returns true for. `null` if there are none. |
| `pluck()` | One property of each |
| `map()` | What your function returns for each |
| `isEmpty()`, `isNotEmpty()` | |
| `all()` | An array, for PHP functions which need one, such as `usort()` |

In Laravel, `collect($switch->interfaces)` gives you one of its own.

Anything else is an array, such as an interface's neighbours or a device's fans.

## Finding your way around

| You want | See |
|---|---|
| What it is, and how long it has been up | [Devices](/hardware/devices) |
| Whether its fans, power supplies, etc. are working | [Health](/hardware/health) |
| Its parts and their serial numbers | [Inventory](/hardware/inventory) |
| Light levels | [Transceivers](/hardware/transceivers) |
| **What is wrong with it** | [Problems](/monitoring/problems) |
| **To be told when something is wrong** | [Nagios checks](/nagios/getting-started) |
| Which ports are up | [Interfaces](/interfaces/interfaces) |
| How busy they are | [Rates and graphs](/monitoring/rates) |
| Why a port has errors | [Errors](/interfaces/interfaces#errors) |
| What is in a port channel | [LAGs](/interfaces/lags) |
| Which ports are in a VLAN | [VLANs](/switching/vlans) |
| **Which port something is plugged in to** | [MAC addresses](/switching/mac-addresses) |
| Which switch is the root | [Spanning tree](/switching/spanning-tree) |
| Who has an IP address | [IP addresses and ARP](/routing/ip-addresses) |
| Which BGP sessions are down | [BGP](/routing/bgp) |
| Which other routers it is talking to | [OSPF, IS-IS and BFD](/routing/ospf-isis-bfd) |
| Which router has the shared address | [VRRP and HSRP](/routing/vrrp) |
| Which switches are in a stack | [Stacks and MLAG](/switching/stacks-mlag) |
| What a port is connected to | [Neighbours](/network/neighbours) |
| **A map of the whole network** | [Network discovery](/network/topology) |
| Anything else | [Using the MIBs](/advanced/mibs) |
