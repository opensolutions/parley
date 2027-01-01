# The checks

`check_parley <check> --help` has every option of each. These are what they are for.

| Check | | |
|---|---|---|
| [`problems`](#problems) | Everything below that needs no options, in one | |
| [`hardware`](#hardware) | Fans, power supplies, temperatures and alarms | |
| [`cpu`, `memory`, `disk`](#cpu-memory-and-disk) | How much of each is used | |
| [`uptime`](#uptime) | If it has restarted | |
| [`ports`](#ports) | If one has gone up or down, or is down and should not be | |
| [`errors`, `traffic`](#errors-and-traffic) | Errors, and how busy each port is | Since the last time |
| [`optics`](#optics) | Light levels | |
| [`lags`](#lags) | LAGs with a port missing | |
| [`bgp`](#bgp) | Sessions which are down | |
| [`routing`](#routing) | OSPF, IS-IS, BFD and VRRP | |
| [`stack`, `mlag`](#stacks-and-mlag) | Switches which work together | |
| [`tables`](#hardware-tables) | How full those in its chips are | Arista only |
| [`config`](#config) | If a change has not been saved | Arista and Cisco only |

## Options for most of them

| Option | |
|---|---|
| `--warning`, `--critical` | Levels, [as below](#levels) |
| `--interface` | Only interfaces with a name or description which matches this |
| `--ignore` | Leave out whatever matches this |
| `--expect` | How many there should be, [as below](#how-many-there-should-be) |
| `--no-critical` | Nothing is worse than a warning |
| `--verbose` | Everything that it looked at |

`--interface`, `--ignore` and the like are regular expressions, without anything around them. Capitals do not matter. They match any part, so
`--ignore=xe-0/0/1` is also xe-0/0/10. For just the one, use `--ignore='^xe-0/0/1$'`.

### Levels

If the device or transceiver has its own limits for something, such as light or temperature, then those are used. Otherwise, these are:

| | Warning | Critical |
|---|---|---|
| Disks, as a percentage | Over 90 | Over 95 |
| Any other percentage | Over 75 | Over 90 |
| Temperature, in C | Over 75 | Over 90 |
| Light received, in dBm | Under -20 | Under -25 |

Use `--warning` and `--critical` for others. With nothing after it, such as `--critical=`, there is no level at all. They are as for any other
Nagios plugin:

| | A problem if it is |
|---|---|
| `80` | Over 80, or under 0 |
| `10:` | Under 10 |
| `-14:` | Under -14 |
| `10:20` | Under 10 or over 20 |
| `~:80` | Over 80, and unlike `80` it can be under 0, such as a temperature |
| `@10:20` | From 10 to 20 |

### How many there should be

A device cannot say that something is missing if it has forgotten that it was ever there. Most do that soon after they lose an OSPF neighbour or
a member of a stack, and some do with a power supply. An empty slot can also be on purpose. So if you know how many there should be, say so:

```sh
check_parley routing --host=router1 --expect=vrrp:2
```

<<< @/examples/nagios.txt#routing{txt}

| | |
|---|---|
| `hardware` | `power`, `fans` |
| `routing` | `ospf`, `isis`, `bfd` and, for how many this router is active for, `vrrp` |
| `stack` | `members` |

For more than one, put a comma between them: `--expect=ospf:2,bfd:4`.

## problems

This is [all that Parley can see is wrong](/monitoring/problems), using the limits that the device itself has. See
[one service or many](/nagios/configuration#one-service-or-many) for when to use it.

To leave some out, use `--skip` with the kinds: `--skip=disk,bgp`. `--ignore` leaves out any problem with a description or interface which
matches.

## hardware

- A fan or power supply which has **failed** is critical.
- One which is **off**, or is not there, is only a problem if there are then fewer than `--expect`. MikroTik cannot tell one which is not
  plugged in from one which has failed, and so that is critical.
- **Temperatures** are compared with the device's own limits, or with [ours](#levels) if it has none. `--warning` and `--critical` are as well as
  the device's own.
- **Alarms** are only for Juniper. Use `show chassis alarms` to see what one is about, as it does not say over SNMP.

`--skip=fans,power,temperature,alarms` leaves out any of those.

## cpu, memory and disk

All of these are percentages. `cpu` and `memory` are a warning over 75 and critical over 90, and `disk` is a warning over 90 and critical over 95.

For a processor with a number of cores, `cpu` is their average. `--each` compares each of them.

```sh
check_parley disk --host=switch1
```

<<< @/examples/nagios.txt#disk{txt}

## uptime

Critical if the device has restarted in the last hour. `--restarted-within` is for another time in seconds, which has to be longer than it is
between checks.

::: tip Not every 497 days
What SNMP has for the uptime starts again from zero after 497 days, which many checks take to be a restart. This one does not: it uses
[another that lasts](/hardware/devices#system) if the device has it and, if not, what the uptime was the last time.
:::

## ports

Ports go up and down all the time, and for most that is only information. For some it is serious for as long as it lasts. So what this does is
by what each port is for, which it gets from a description like those that LibreNMS and Observium use:

```txt
Core: router2
Transit: Example Provider (AS64500)
Peering: Example IXP
Cust: Example Customer
```

| | If it is down | If it went up or down in the last hour |
|---|---|---|
| `Core`, `Transit`, `Peering` | Critical, until it is up again or is shut down in the device's config | Warning |
| Anything else, such as `Cust` | | Warning |

A port which the device itself has [disabled](/interfaces/interfaces#disabled-by-the-device) is critical, and one which is half duplex is a
warning, whatever it is for. One that is shut down in the config is never a problem.

### Choosing what matters

| Option | |
|---|---|
| `--must-be-up` | The types which are critical for as long as they are down, in place of `core,transit,peering`. With nothing after it, none are. |
| `--should-be-up` | The types which are a warning for as long as they are down |
| `--changed-within` | How many seconds to say that a port has gone up or down for, in place of an hour. Use 0 to not say. |
| `--type`, `--not-type` | Only ports of these types, or all but these |
| `--all` | Every kind of interface, such as VLANs |

A type is whatever is before the colon, and so you can use words of your own. Capitals do not matter:

```sh
check_parley ports --host=switch1 --must-be-up=core,transit,ptp --should-be-up=peering
```

When a device has just started, its ports coming up does not count as a change.

### Use two services

A service has one state. If someone acknowledges a core port which is down, they would not then hear of anything else on that switch. So have one
for those which matter, and another for the rest:

```nginx
define service {
    use                     parley-service
    hostgroup_name          parley-important-ports
    service_description     Important ports
    check_command           check_parley!ports!--type=core,transit,peering
}

define service {
    use                     parley-service
    hostgroup_name          parley-devices
    service_description     Port changes
    check_command           check_parley!ports!--not-type=core,transit,peering
}
```

Nagios then repeats the first for as long as a port is down, as often as its `notification_interval` says. `--type` is `UNKNOWN` if a device has no
such ports, in case it is the description that is wrong.

### Ports in a LAG

- If a port is down but its LAG is still up, that is a warning for as long as it lasts.
- If the whole LAG is down then that is critical, and is said once rather than for each port.

The type can be in the description of the LAG, of its ports, or both. A port which has left its LAG is still known to be part of it if the device
says so, which most do with LACP.

## errors and traffic

Interfaces only count, so these keep what each had the last time in a small file, and say what has changed since.

`errors` is for errors on ports. Any at all is a warning, and over 100 a minute is critical:

```txt
WARNING: et1 (to core1): 20 errors received in 5 minutes (FCS 15)
```

What kind they are is there if the device says. `--discards` is to also count packets that were dropped, which is usually because a port was
too busy.

`traffic` is for how busy each port and LAG is, as a percentage of its speed: a warning over 75 and critical over 90. It is mostly useful for
its graphs.

The first time has nothing to compare with, and is `OK`. So is the next after a device restarts. They need
[`max_check_attempts 1`](/nagios/configuration#those-which-compare-with-the-last-time).

The files are in the system's temporary directory, in one that only the user which Nagios runs as can use. `--state-dir` is for another.

## optics

Compares light sent and received, temperature, voltage and current with the transceiver's own limits:

```sh
check_parley optics --host=switch1
```

<<< @/examples/nagios.txt#optics{txt}

Only ports which are up are checked, as no light is normal for one which is not.

Crossing one of its warning limits is a warning, and one of its alarm limits is critical.

Some devices do not say what the limits are, such as Extreme and MikroTik. For those, light received is a warning under -20 dBm and critical under
-25, and temperature is a warning over 75 C and critical over 90. So little light is not enough for nearly any transceiver, but many need more: one
for 10GBASE-LR needs about -14. So it is better to give your own if you know what you have. They are then used for the light received in place of any
limits that the transceiver has:

```sh
check_parley optics --host=switch1 --warning=-14: --critical=-18:
```

Use `--interface` to have a service for each kind, as long and short range transceivers need different ones.

## lags

| | |
|---|---|
| Critical | A LAG is down, unless it has no ports and no description as it is then not in use |
| Warning | A port in one is down, its LACP is not working, or it should be in one [but is not](/interfaces/lags#ports-which-should-be-in-a-lag) |

## bgp

A warning for any session which is down, and critical if all of them are. Those shut down in the device's config are left out.

```txt
WARNING: BGP with Meta Platforms, Inc. (AS32934) at 192.0.2.3 [Meta PNI]: active for 2 hours 5 minutes, and the last error was Hold Timer Expired
```

| Option | |
|---|---|
| `--important` | Critical if any of these are down, such as your transit |
| `--critical` | Critical if more than this many are down |
| `--peer`, `--ignore` | Only these sessions, or not these |
| `--up-for` | A warning if a session came up less than this many seconds ago. Without it, one which goes down and up between checks is missed. |
| `--min-prefixes` | A warning if a session is up, but has sent fewer than this |

`--important`, `--peer` and `--ignore` match the address, the description, the VRF, or the AS as in AS64500. So that one is not also another, use
`'^AS64500$'`.

It also has a warning for a session which is close to [its limit on prefixes](/routing/bgp#limits), if the device says what that is.

### Names of networks

The name for each AS is from [Team Cymru](https://www.team-cymru.com/ip-asn-mapping), who have these in DNS. Only those which are in a message
are looked up, and the names are then kept for 30 days. If DNS does not work, you get just the number. Private AS numbers are never looked up.

`--no-as-names` turns this off. Otherwise, your DNS server and Team Cymru can see which networks you have asked about.

## routing

OSPF, IS-IS, BFD, and VRRP or HSRP. A neighbour which is stuck, or a BFD session which is down, is critical. VRRP which is not running is a
warning.

**Use `--expect` with this.** Most routers forget [a neighbour which is lost](/routing/ospf-isis-bfd#lost), and there is then nothing wrong to
see.

With Arista's eAPI, VRRP needs [more rights than usual](/introduction/arista-eapi#on-the-device), and is left out if the user does not have
them.

## stacks and MLAG

`stack` is for a Virtual Chassis or StackWise. Use `--expect=members:3`, as a switch which has been lost may not be listed.

`mlag` is for Arista with eAPI, and Cisco's vPC. Not being able to reach the other switch is critical, and so is the link to it being down. A LAG
which is only up on one of them is a warning. Check both switches, as [each may only see some of this](/switching/stacks-mlag#mlag).

## hardware tables

How full the [tables in the chips](/hardware/health#hardware-tables) of an Arista are, for routes, MAC addresses, etc. Over 75% is a warning, and
over 90% is critical.

## config

A warning if the config was changed over an hour ago and has not been saved, as it would then be lost in a restart. `--unsaved-for` is for
another time in seconds.
