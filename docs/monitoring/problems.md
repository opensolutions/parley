# What is wrong

`$switch->problems()` looks for everything that we can see is wrong, on any vendor:

<<< @/examples/problems.php#all{php}

<<< @/examples/problems.txt#all{txt}

Each problem has a `kind`, a `severity`, a `description` for a person to read and, if it is about one, the `interface`. They are in a
[collection](/introduction/how-it-works#collections), with the filters `critical()`, `ofKind()` and `onInterface()`:

<<< @/examples/problems.php#filter{php}

<<< @/examples/problems.txt#filter{txt}

To look for only some kinds, ask for just those. That is quicker, as only what they need is requested from the device:

```php
$switch->problems(ProblemKind::Hardware, ProblemKind::Temperature);
```

## What it looks for

| `ProblemKind::` | | Severity |
|---|---|---|
| `Alarm` | The device has [raised an alarm](/hardware/health#alarms) itself. Juniper only. | As the device says |
| `Hardware` | A [fan or power supply](/hardware/health) has failed, or has a warning | Critical, or a warning |
| `Temperature` | One is outside of the limits that the device has for it | Critical, or a warning |
| `HardwareTable` | One of the [tables in its chips](/hardware/health#hardware-tables) is at least 75% full. Arista only. | Critical from 90%, or a warning |
| `Transceiver` | Light, temperature, voltage or current is [outside of its limits](/hardware/transceivers#readings), on a port which is up | Critical, or a warning |
| `ErrorDisabled` | The device has [disabled a port](/interfaces/interfaces#disabled-by-the-device). Arista and Cisco only. | Critical |
| `Lag` | A port is [not in the LAG that it should be](/interfaces/lags#ports-which-should-be-in-a-lag), is down while part of one, or its LACP is not working | Warning |
| `Duplex` | A port is up at half duplex | Warning |
| `Bgp` | A [session](/routing/bgp) is not established | Critical |
| `BgpPrefixLimit` | A peer has sent nearly as many prefixes as [it is allowed to](/routing/bgp#limits) | Critical from 100%, or a warning |
| `Ospf`, `Isis` | A [neighbour](/routing/ospf-isis-bfd) is there, but is stuck. One which has [been lost](/routing/ospf-isis-bfd#lost) is not here. | Critical |
| `Bfd` | A [session](/routing/ospf-isis-bfd#bfd) is down | Critical |
| `VirtualRouter` | [VRRP or HSRP](/routing/vrrp) is not running on an interface which is not shut down | Warning |
| `Stack` | A [member](/switching/stacks-mlag#stacks) is not ready. Cisco only. | Critical |
| `Stack` | A port between members is down. Juniper only. | Warning |
| `Mlag` | It [cannot reach the other switch](/switching/stacks-mlag#mlag), or the link to it is down. Arista's eAPI and Cisco only. | Critical |
| `Mlag` | The two switches' config does not agree, or a LAG is only up on one of them | Warning |
| `Disk` | One is at least [90% full](/hardware/health#disks) | Critical from 95%, or a warning |

What a device does not say cannot be here, and so if this is empty it means that we found nothing, not that all is well.
[Vendors](/reference/vendors) has what each supports.

## What it leaves out

- **Anything shut down in the device's config**, as that is on purpose.
- **Ports which are down**, unless they are in a LAG. We cannot know if something should be plugged in. If you do, such as from the
  [description](/interfaces/interfaces#descriptions), look for those yourself:

```php
$down = $switch->interfaces->physical()->enabled()
    ->filter(fn ($if) => !$if->isUp() && $if->description?->type === 'core');
```

- **Neighbours and stack members which have gone**, as most devices forget them. Keep what you had before, and compare.
- **Errors and dropped packets**, as what matters is whether there are more of them than before. See [rates](/monitoring/rates).

## Using it for alerts

For Nagios, Icinga, etc. there is [a command for this](/nagios/getting-started). For anything else:

- Compare the `kind` and the interface's name, rather than the `description`, to see if a problem is the same one as last time. A
  description can include a measurement, and we may change the words.
- This asks the device for nearly everything, which can take a while on a big one. Once every few minutes is reasonable.
- A device which does not answer [throws an exception](/introduction/errors), and does not return a problem.
