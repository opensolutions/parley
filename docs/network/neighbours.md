# Neighbours

Most switches and routers tell whatever is at the other end of each cable who they are, using LLDP or, with Cisco, CDP. MikroTik has its
own, MNDP.

<<< @/examples/neighbours.php#example{php}

<<< @/examples/neighbours.txt{txt}

`$if->neighbours` is a list, as there can be more than one if there is something in between which passes these on.

| Property | |
|---|---|
| `name` | Usually its host name, which can include its domain |
| `port` | The interface at its end |
| `portDescription` | What that interface is called or described as |
| `description` | Usually its software version |
| `platform` | What it is. Only with CDP and MNDP. |
| `addresses` | The IP addresses to manage it with |
| `capabilities` | What it says that it does. Or use `is(Capability::Bridge)`. |
| `chassisId`, `portId` | What identifies it and its interface. Only with LLDP, except that MNDP also has a MAC address as the first. |
| `nativeVlan` | Only with CDP |
| `protocol` | `Lldp`, `Cdp` or `Mndp`. If it uses both, you get one neighbour with what each of them has. |

All but `protocol` can be `null` or empty, as devices choose what to send.

::: tip Bridge is a switch
That is the name that LLDP uses. `Router` is a router, and many devices are both.
:::

## Checking your cabling

As a port knows what is at the other end, you can compare that with what should be. For example, if your descriptions have the name
of what each port goes to:

```php
foreach ($switch->interfaces->physical()->up() as $if) {
    foreach ($if->neighbours as $neighbour) {
        $name = strtok($neighbour->name ?? '', '.');

        if ($name !== false && !str_contains($if->alias ?? '', $name)) {
            echo "{$if->name} is described as {$if->alias} but goes to $name\n";
        }
    }
}
```

## Differences that you can see

**Junos** does not send the name of an interface which has a description, and so then `port` is that description. Its `portId` is the
ifIndex. [Network discovery](/network/topology) allows for this.

To find a whole network rather than just what is next to one switch, see [network discovery](/network/topology).
