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

## Finding your way around

| You want | See |
|---|---|
| What it is, and how long it has been up | [Devices](/hardware/devices) |
| Whether its fans, power supplies, etc. are working | [Health](/hardware/health) |
| Light levels | [Transceivers](/hardware/transceivers) |
| **What is wrong with it** | [Problems](/monitoring/problems) |
| Which ports are up | [Interfaces](/interfaces/interfaces) |
| How busy they are | [Rates and graphs](/monitoring/rates) |
| Why a port has errors | [Errors](/interfaces/interfaces#errors) |
| What is in a port channel | [LAGs](/interfaces/lags) |
| Which ports are in a VLAN | [VLANs](/switching/vlans) |
| **Which port something is plugged in to** | [MAC addresses](/switching/mac-addresses) |
| Which switch is the root | [Spanning tree](/switching/spanning-tree) |
| Who has an IP address | [IP addresses and ARP](/routing/ip-addresses) |
| Which sessions are down | [BGP](/routing/bgp) |
| What a port is connected to | [Neighbours](/network/neighbours) |
| **A map of the whole network** | [Network discovery](/network/topology) |
| Anything else | [Using the MIBs](/advanced/mibs) |
