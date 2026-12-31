# Vendors

## Checked on real devices

We test against recordings of these with every change:

| Device | LAGs | Light levels |
|---|---|---|
| Juniper MX204, Junos 23.4 | ✓ Match the CLI | From the device, not compared with the CLI |
| Juniper EX4600, Junos 20.4 | ✓ Match the config | From the device, not compared with the CLI |
| Cisco Catalyst 3560-X, IOS 15.2 | ✓ Match the CLI | From the device, not compared with the CLI |
| Extreme X670-G2, EXOS 22.6 | ✓ Match the config | ✓ Match the CLI, except as below |
| Arista 7280SR, EOS 4.18 | From a public recording, not compared with the CLI | The same |

## What each supports

This is from those devices. Other models and versions could differ.

| | Arista | Cisco IOS | Extreme | Juniper |
|---|---|---|---|---|
| LAGs | ✓ | ✓ | ✓ | ✓ |
| Media type | ✓ | ✓ | ✓ | ✓ |
| Media status and auto-negotiation | ✓ | | ✓ | |
| Light levels | ✓ | ✓ | ✓ | ✓ |
| Limits, and so the status of a reading | ✓ | ✓ | | ✓ |

## Extreme

- A LAG is [also its first physical port](./lags#differences-that-you-can-see).
- `outDiscards` is Extreme's own counter of packets dropped due to congestion, as the standard counter does not have these. We have not
  yet checked this on a real device.
- Over SNMP, light received, temperature, voltage and bias lose their decimal places: -6.26 dBm is -6. Light sent is exact.
- There are no limits, even though the CLI has them.

## Cisco

- LAGs with LACP work. Those with PAgP, or with `channel-group mode on`, are untested.
- NX-OS and IOS XR are recognised, but otherwise untested.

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

Is yours missing, or wrong? [A recording](./contributing#adding-a-device) is the best way to help.
