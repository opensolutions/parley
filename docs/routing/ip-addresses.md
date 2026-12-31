# IP addresses and ARP

## The addresses of an interface

<<< @/examples/ip-addresses.php#addresses{php}

<<< @/examples/ip-addresses.txt#addresses{txt}

`$if->ipAddresses` has both IPv4 and IPv6. Each has an `address`, a `prefixLength` and `isIpv6()`. As a string, it is both parts.

On a router, addresses are often on a subinterface or a VLAN's interface rather than on the port.

## ARP

The device's ARP table is the MAC address of each IP address that it has been talking to. For IPv6, this is from neighbour discovery,
and is in the same list:

<<< @/examples/ip-addresses.php#arp{php}

<<< @/examples/ip-addresses.txt#arp{txt}

Each also has `isStatic`, for those which are from its config.

This is a [collection](/introduction/how-it-works#collections). To look something up:

```php
$router->arpTable->forIp('192.0.2.1')->first()?->macAddress;
$router->arpTable->forMac('001b.2c3d.4e5f')->pluck('ipAddress');
```

An IPv6 address can be shortened or not, and a MAC address can be [in any format](/switching/mac-addresses#other-formats). There are also
`onInterface()` and `dynamic()`, which has those that are not static.

::: warning This is not the MAC table
ARP is only what the device itself talks to, so ask the **router** of a network rather than its switches. To find which port a MAC
address is on, ask the **switches**: see [MAC addresses](/switching/mac-addresses#find-where-something-is-plugged-in).
:::
