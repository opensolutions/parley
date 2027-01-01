# Devices

`$client->device()` is where everything starts:

<<< @/examples/device.php#example{php}

<<< @/examples/device.txt{txt}

## System

`$switch->system` is what someone has configured the device to say about itself, and how long it has been up.

| Property | |
|---|---|
| `name` | Also available as `$switch->name` |
| `description` | Often a long string with the model and version, in the vendor's own format |
| `uptime` | In seconds |
| `contact` | |
| `location` | |

::: tip The uptime is that of the SNMP agent
That usually starts with the device. What SNMP has for it goes back to zero after about 497 days, but we allow for that if the device also
has the time of its SNMP engine, as nearly all do. `$client->engine()->boots` is how many times the agent has started.
:::

## Platform

`$switch->platform` is what the device is.

| Property | Example |
|---|---|
| `vendor` | Juniper Networks |
| `model` | EX4600-40F |
| `os` | JUNOS |
| `osVersion` | 20.4R3.8 |
| `osDate` | When that version was built, as a `DateTimeImmutable`. Not all devices say. |
| `serialNumber` | For those of its parts, see [inventory](/hardware/inventory) |

The [vendors](/reference/vendors) page has those that we know.

## Changes to its config

`$switch->lastConfigChange` is when its config was last changed, which is useful to know when to back it up:

```php
$change = $switch->lastConfigChange;

echo "Changed {$change?->time?->format('Y-m-d H:i')} by {$change?->user}\n";

if ($change?->isSaved === false) {
    echo "This would be lost if the device restarted\n";
}
```

| | Arista | Juniper | Cisco |
|---|---|---|---|
| `time` | ✓ | ✓ | ✓ |
| `user` | `null` | ✓ | `null` |
| `isSaved` | `true`, or `null` if we do not know | Always `true`, as a commit saves it | ✓ |

For any other vendor `lastConfigChange` is `null`.

## Everything else

| | |
|---|---|
| `$switch->interfaces` | All of its [interfaces](/interfaces/interfaces) |
| `$switch->interface('Gi0/1')` | One of them, by name or ifIndex |
| `$switch->findInterface('Gi0/1')` | The same, but `null` if there is no such interface |
| `$switch->lags`, `unattachedLagPorts` | [LAGs](/interfaces/lags) |
| `$switch->health` | [Temperatures, fans, power supplies, processors, memory, disks, alarms and hardware tables](/hardware/health) |
| `$switch->inventory` | [Its parts and their serial numbers](/hardware/inventory) |
| `$switch->vlans` | [VLANs](/switching/vlans) |
| `$switch->macTable`, `macTableFor()` | [MAC addresses](/switching/mac-addresses) |
| `$switch->spanningTree` | [Spanning tree](/switching/spanning-tree) |
| `$switch->arpTable` | [ARP](/routing/ip-addresses#arp) |
| `$switch->stack`, `mlag` | [Stacks and MLAG](/switching/stacks-mlag) |
| `$switch->bgp` | [BGP](/routing/bgp) |
| `$switch->ospf`, `isis`, `bfdSessions` | [OSPF, IS-IS and BFD](/routing/ospf-isis-bfd) |
| `$switch->virtualRouters` | [VRRP and HSRP](/routing/vrrp) |
| `$switch->routeCount` | [How many routes there are](/routing/ospf-isis-bfd#how-many-routes-there-are) |
| `$switch->lastConfigChange` | [Changes to its config](#changes-to-its-config) |
| `$switch->problems()` | [What is wrong](/monitoring/problems) |
