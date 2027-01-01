---
layout: home

hero:
  name: Parley
  text: One model for every network device
  tagline: Vendor and protocol independent access to switches and routers, for PHP. Over SNMP and Arista's eAPI, with gNMI planned.
  actions:
    - theme: brand
      text: Get started
      link: /introduction/getting-started
    - theme: alt
      text: Moving from OSS_SNMP
      link: /reference/moving-from-oss-snmp

features:
  - title: Vendor and protocol independent
    details: Ask for a LAG's members or a port's light levels in the same way, whoever made the device and however it is queried.
    link: /reference/vendors
  - title: Joined up
    details: From an interface to its LAG, its VLANs and its transceiver, without looking up an index.
    link: /interfaces/interfaces
  - title: Find where it is plugged in
    details: Every MAC address, with its port and VLAN, whichever of the many ways the switch has them.
    link: /switching/mac-addresses
  - title: Map your network
    details: Start with one switch and follow LLDP and CDP to find the rest, with both ends of every link.
    link: /network/topology
  - title: See what is wrong
    details: Failed fans and power supplies, weak light, BGP sessions which are down, and ports missing from a LAG.
    link: /monitoring/problems
  - title: Ready for Nagios
    details: One command to check hardware, light levels, errors, LAGs and BGP, whoever made the device.
    link: /nagios/getting-started
  - title: Full detail when you need it
    details: With SNMP, there are also classes generated from the MIBs themselves, with real types and enums, that your editor can complete.
    link: /advanced/mibs
---
