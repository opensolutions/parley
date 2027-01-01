# Vendors

## What each supports

- **✓** works with a recording of a real device, which we test with every change
- **○** is written from the vendor's MIBs, and has not been checked by us on a real device
- **✗** is something that the device does not say over SNMP
- **–** is something that we do not ask it for

| | Arista | Cisco IOS | Extreme | Juniper | Huawei | MikroTik | Nokia SR OS |
|---|---|---|---|---|---|---|---|
| [Interfaces](/interfaces/interfaces) | ✓ | ✓ | ✓ | ✓ | ○ | ✓ | ○ |
| [LAGs](/interfaces/lags) | ✓ | ✓ | ✓ | ✓ | ○ | Not their members ○ | ○ |
| [LACP detail](/interfaces/lags#lacp) | ✓ | ✓ | ✗ | ✓ | ○ | ✗ | ○ |
| [Errors and duplex](/interfaces/interfaces#errors) | ✓ | ○ | ○ | ✓ | ○ | Not duplex ✓ | ○ |
| [Ports it has disabled](/interfaces/interfaces#disabled-by-the-device) | ○ | ○ | – | – | – | ✗ | – |
| [Alarms](/hardware/health#alarms) | – | – | – | ✓ | – | – | – |
| [Hardware tables](/hardware/health#hardware-tables) | ✓ | – | – | – | – | – | – |
| [Inventory](/hardware/inventory) | ✓ | ✓ | ✓ | ✓ | ○ | ✓ | ○ |
| [Disks](/hardware/health#disks) | ✓ | – | – | ✓ | – | ✓ | – |
| [Queues](/interfaces/interfaces#queues) | ✓ | – | – | ✓ | – | – | – |
| [Changes to its config](/hardware/devices#changes-to-its-config) | ✓ | ○ | – | ✓ | – | – | – |
| [Light levels](/hardware/transceivers) | ✓ | ✓ | ✓ | ✓ | ○ | ○ | ○ |
| [Limits for those](/hardware/transceivers#readings) | ✓ | ✓ | ✗ | ✓ | ○ | ✗ | ○ |
| [Media status and auto-negotiation](/hardware/transceivers#media) | ✓ | ✗ | ✓ | ✗ | ○ | ✗ | ○ |
| [Health](/hardware/health) | ✓ | ✓ | ✓ | ✓ | ○ | ✓ | ○ |
| [VLANs](/switching/vlans) | ✓ | ✓ | ✓ | ✓ | ○ | ✗ | ○ |
| [MAC addresses](/switching/mac-addresses) | ✓ | ✓ | ✓ | ✓ | ○ | Not their VLANs ✓ | ○ |
| [Spanning tree](/switching/spanning-tree) | ○ | ✓ | ○ | ✓ | ○ | ○ | ○ |
| [Neighbours](/network/neighbours) | ✓ | ✓ | ✓ | ✓ | ○ | ✓ | ○ |
| [IP addresses and ARP](/routing/ip-addresses) | ○ | ○ | ○ | ○ | ○ | ○ | ○ |
| [BGP](/routing/bgp), including IPv6 | ○ | ○ | IPv4 only ○ | ○ | ○ | ✗ | ○ |
| [BGP prefix limits](/routing/bgp#limits) | ○ | ○ | ✗ | ✗ | ○ | ✗ | – |
| [OSPF](/routing/ospf-isis-bfd) | ○ | ○ | ○ | ○ | ○ | ✗ | ○ |
| [IS-IS](/routing/ospf-isis-bfd#is-is) | ○ | ○ | ○ | ○ | ○ | ✗ | ○ |
| [BFD](/routing/ospf-isis-bfd#bfd) | eAPI only ✓ | ○ | ○ | ○ | ○ | ✗ | ○ |
| [VRRP](/routing/vrrp) | ○ | ○ and HSRP | ○ | ○ | ○ | ✗ | ○ |
| [Route counts](/routing/ospf-isis-bfd#how-many-routes-there-are) | ○ | ○ | ○ | ○ | ○ | ✓ | ○ |
| [Stacks](/switching/stacks-mlag) | – | ○ | – | ○ | – | – | – |
| [MLAG](/switching/stacks-mlag#mlag) | eAPI only ○ | NX-OS ○ | – | – | – | – | – |

IP addresses, BGP and the other routing protocols are ○ for everyone as we [never keep them](/reference/contributing#adding-a-device) in a
recording. We have checked OSPF, IS-IS, VRRP, HSRP and stacks against public recordings of Cisco and Juniper devices.

For any other vendor, what is in the standard MIBs should work: interfaces, LACP, VLANs, MAC addresses, spanning tree, LLDP, IP addresses, BGP
with IPv4, OSPF, IS-IS, BFD and VRRP.

## The devices that we have

| Device | Compared with the device's own CLI or config |
|---|---|
| Juniper MX204, Junos 23.4 | LAGs |
| Juniper EX4600, Junos 20.4 | LAGs |
| Cisco Catalyst 3560-X, IOS 15.2 | LAGs |
| Extreme X670-G2, EXOS 22.6 | LAGs and light levels |
| MikroTik RB5009UPr+S+, RouterOS 7.25 | Nothing yet |
| Arista 7280CR3A, EOS 4.35 | Nothing yet |
| Arista 7280SR, EOS 4.18 | Nothing, as this is a public recording. It only has some of what is above. |

Models and versions differ, even from the same vendor.

## Arista

- Everything above is with SNMP. There is also [their own API](/introduction/arista-eapi), which gives the same `Device` and says a little
  more about some things. We compare the two using recordings of the same 7280CR3A,
  running EOS 4.35. Other versions may differ.
- With eAPI, trunk ports, ports in a spanning tree, ports that it has disabled, EVPN sessions, IPv6, OSPF, IS-IS,
  VRRP, MLAG and disks are written from Arista's own
  examples or documentation, as that switch does not use them.

## Extreme

- A LAG is [also its first physical port](/interfaces/lags#differences-that-you-can-see).
- `outDiscards` is Extreme's own counter of packets dropped due to congestion, as the standard counter does not have these. We have not
  yet checked this on a real device.
- Over SNMP, light received, temperature, voltage and bias lose their decimal places: -6.26 dBm is -6. Light sent is exact.
- There are no limits, even though the CLI has them.

## Cisco

- LAGs with LACP work. Those with PAgP, or with `channel-group mode on`, are untested.
- MAC addresses need [some config for v3](/switching/mac-addresses#cisco).
- NX-OS, IOS-XE and IOS XR are untested on real devices.

## Juniper

- VLANs and MAC addresses work with the CLI from before and after ELS. Only the latter is checked on a real device.
- A neighbour's `port` can be [its description](/network/neighbours#differences-that-you-can-see).

## MikroTik

- RouterOS says little about routing or VLANs over SNMP. As far as we can tell, it does not have BGP, OSPF, VRRP, the VLANs of its bridges or
  the members of a bond.
- What it does have that is not in the standard MIBs is from its own: its version and serial number, health, light levels, neighbours and
  errors. Older versions have less of these.
- It says that a power supply has failed if that is not plugged in, and so a spare which is not in use is a
  [problem](/monitoring/problems).
- We have a recording of an RB5009. It does not have anything in its SFP port, and so light levels, fans and power supplies are only checked
  against public recordings. Those are of about 15 models, from a hAP to a CCR2004.

## Nokia SR OS

- [VLANs](/switching/vlans#differences-that-you-can-see) are the tags which services use, and [MAC addresses](/switching/mac-addresses#nokia-sr-os)
  are those of its VPLS services.
- SR Linux is recognised, but only what is in the standard MIBs would work.

## Brocade and Foundry

- [Health](/hardware/health) is from Foundry's own MIB, for IronWare. We have only checked that against public recordings of a CER and a
  stack of ICX.

## Recognised

We know these well enough for `$switch->platform`. Unless they are above, that is from examples of what they say about themselves
rather than from real devices.

| Vendor | OS |
|---|---|
| Alcatel-Lucent | AOS |
| Allied Telesis | AW+ |
| Arista | EOS |
| Brocade, Foundry Networks | IronWare, NOS |
| Cisco Systems | IOS, IOS-XE, IOS XR, NX-OS |
| Cumulus Networks | Cumulus Linux |
| Dell | FTOS |
| Extreme Networks | ExtremeXOS, SLX |
| FiberStore | FSOS |
| H3C | Comware |
| Hewlett-Packard | ProCurve, ArubaOS-CX |
| Hitachi Cable, IgniteNet, MRV | |
| Huawei | VRP |
| Juniper Networks | JUNOS |
| MikroTik | RouterOS |
| Nokia | SR Linux, SR OS |
| Quanta | VxWorks |
| | Linux, including Ubuntu |

Standard features, such as interfaces and their counters, should work on anything with an SNMP agent.

Is yours missing, or wrong? [A recording](/reference/contributing#adding-a-device) is the best way to help.
