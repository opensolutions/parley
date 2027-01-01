# OSPF, IS-IS and BFD

## OSPF

<<< @/examples/routing.php#ospf{php}

<<< @/examples/routing.txt#ospf{txt}

`$router->ospf` is `null` if the device does not use OSPF, or does not say. It has the device's own `routerId`, and its `neighbours` for
both versions.

| Property | |
|---|---|
| `routerId` | The neighbour's |
| `address` | The neighbour's. For OSPFv3 it is link-local. |
| `version` | 2, or 3 which is usually for IPv6 |
| `state` | `Full`, `TwoWay`, `ExchangeStart`, etc. Or use `isUp()` and `isDown()`. |
| `interface` | This router's. `null` if we cannot tell, such as if it does not say what its addresses are. |
| `area` | For example: 0.0.0.0 |
| `priority` | For becoming the designated router |
| `stateChanges` | How many times the state has changed, or there has been an error |
| `instance` | The VRF, which only Arista's eAPI has. `null` is the default one. |

::: tip Two-way is fine
On a network with several routers, each is only `Full` with the designated router and its backup, and is `TwoWay` with the others. So
`isUp()` is either of those.
:::

## IS-IS

`$router->isis` is also `null` if it is not used. It has the device's own `systemId`, and its `adjacencies`:

```php
foreach ($router->isis->adjacencies ?? [] as $adjacency) {
    $since = $adjacency->upSince?->format('Y-m-d H:i');
    echo "{$adjacency->systemId} on {$adjacency->interface?->name}: up since $since\n";
}
```

| Property | |
|---|---|
| `systemId` | The other router's, such as 1921.6800.1001 |
| `name` | The other router's, which only Arista's eAPI has |
| `state` | `Up`, `Initialising`, `Down` or `Failed`. Or use `isUp()` and `isDown()`. |
| `levels` | A list with 1, 2 or both |
| `interface`, `addresses` | This router's interface, and the other's IP addresses |
| `upSince` | A `DateTimeImmutable`, or `null` if it is not up |
| `instance` | As above |

## BFD

BFD notices quickly when a path fails, so that BGP and others do not have to wait:

<<< @/examples/routing.php#bfd{php}

<<< @/examples/routing.txt#bfd{txt}

Each session has an `address`, a `localAddress` which Cisco does not say, a `state`, an `interface`, `upSince`, the `reason` that it was last down and an
`instance`. There is no `interface` if the other end is more than one hop away. `down()` does not include any which have been shut down in
the config.

::: warning Not for Juniper, or Arista over SNMP
Junos has a MIB of its own for BFD, which we do not have yet. Arista only has this with [eAPI](/introduction/arista-eapi).
:::

## Lost neighbours disappear {#lost}

If the other end of an OSPF or IS-IS link goes away, most routers forget it within a minute or so. It is then not in `down()`, or in
[`problems()`](/monitoring/problems), as there is nothing left to say that it should be there. Those only have neighbours which are
stuck part of the way.

So to be told of one that is lost, keep what you had before and compare:

```php
$now = $router->ospf?->neighbours->up()->pluck('routerId') ?? [];

foreach (array_diff($before, $now) as $routerId) {
    echo "Lost $routerId\n";
}
```

BGP and BFD sessions do not have this problem if they are in the device's config.

## How many routes there are

<<< @/examples/routing.php#routes{php}

<<< @/examples/routing.txt#routes{txt}

Any of these can be `null` if the device does not say, and so can `routeCount` itself. A sudden change is worth knowing about. To see how
full the router is, [hardware tables](/hardware/health#hardware-tables) are better if it has those.
