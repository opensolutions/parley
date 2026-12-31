# VLANs

<<< @/examples/vlans.php#vlans{php}

<<< @/examples/vlans.txt#vlans{txt}

`$switch->vlans` is an array by VLAN ID, and so `$switch->vlans[10] ?? null` is one of them.

| Property | |
|---|---|
| `id` | The number in the tag |
| `name` | |
| `tagged` | Trunk ports |
| `untagged` | Access ports, and trunk ports which have this as their native VLAN |
| `interfaces` | Both of those |
| `macTable` | See [MAC addresses](/switching/mac-addresses) |

The three with interfaces are [collections](/interfaces/interfaces#many-interfaces).

## The VLANs of an interface

<<< @/examples/vlans.php#interface{php}

<<< @/examples/vlans.txt#interface{txt}

`untaggedVlan` is the VLAN of an access port, or the native VLAN of a trunk. `taggedVlans` is an array by VLAN ID.

::: tip Not the same as InterfaceKind::Vlan
That is the device's own interface in a VLAN, such as Vlan10 or irb.10, with an IP address. What is here is the VLAN itself.
:::

## Differences that you can see

- **Cisco IOS** often allows every VLAN on a trunk. We only list those which exist on the switch.
- **Nokia SR OS** does not really have VLANs, just the tags that services use on each port. The name is that of the service, if only one
  uses the tag.
