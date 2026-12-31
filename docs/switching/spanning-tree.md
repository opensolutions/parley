# Spanning tree

<<< @/examples/spanning-tree.php#tree{php}

<<< @/examples/spanning-tree.txt#tree{txt}

`$switch->spanningTree` is `null` if the device does not use it, or does not say.

| Property | |
|---|---|
| `protocol` | `Stp`, `Rstp`, `Mstp`, `Pvst` or `RapidPvst` |
| `bridge`, `priority` | This switch's MAC address and priority |
| `root`, `rootPriority` | Those of the root. Or use `isRoot()`. |
| `rootPort`, `rootCost` | The interface that leads to the root, and how far it is |
| `topologyChanges` | How many there have been |
| `lastTopologyChange` | How long ago that was, in seconds |
| `instances` | See below |

A `topologyChanges` that keeps going up is often a port which is going up and down.

## Instances

There is usually just one tree. With MSTP there is one for each group of VLANs, and with Cisco's PVST there is one for each VLAN. So
each of the `instances` has:

| Property | |
|---|---|
| `id` | With PVST, the VLAN. With MSTP, the instance. Otherwise zero. |
| `vlans` | Those which use it, if the device says |
| `isRoot` | Whether this switch is the root of this one |
| `root`, `rootPriority` | Those of its root |
| `rootPort`, `rootCost` | The interface that leads to its root, and how far it is |
| `ports` | By ifIndex. Each has an `interface`, `role`, `state` and `cost`. |

::: warning Each instance can have a different root
What `$switch->spanningTree` says itself, including `isRoot()`, is only about the main tree. With PVST that is usually VLAN 1's, so
check the instance of the VLAN that you want.
:::

For example, this Cisco is only the root for VLAN 1, which would be easy to misread:

<<< @/examples/spanning-tree.php#vlans{php}

<<< @/examples/spanning-tree.txt#vlans{txt}

A port's `role` is why it is there: `Root`, `Designated`, `Alternate`, etc. Its `state` is what it is doing: `Forwarding`, `Blocking`, etc.
RSTP calls blocking "discarding", but we have one name for both.
