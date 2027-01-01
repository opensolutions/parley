# BGP

<<< @/examples/bgp.php#sessions{php}

<<< @/examples/bgp.txt#sessions{txt}

`$router->bgp` is `null` if the device does not use BGP, or does not say. It has the device's own `as` and `routerId`, and its `sessions`.

## What is down

`down()` has the sessions which are not established but should be. Those which are shut down in the device's config are left out:

<<< @/examples/bgp.php#down{php}

<<< @/examples/bgp.txt#down{txt}

## Sessions

| Property | |
|---|---|
| `address`, `as`, `routerId` | The peer's |
| `localAddress`, `localAs` | This device's |
| `description` | From the device's config |
| `state` | `Idle`, `Connect`, `Active`, `OpenSent`, `OpenConfirm` or `Established`. Or use `isEstablished()` or `isDown()`. |
| `isEnabled` | Whether it is not shut down in the config |
| `stateFor` | How long it has been established or, if it is not, since it was. In seconds. |
| `prefixes` | See below |
| `updatesReceived`, `updatesSent` | |
| `lastError` | Hold Timer Expired |
| `instance` | The routing instance, or VRF. `null` is the default one. |

::: tip Active means down
It is BGP's name for actively trying to connect. Only `Established` is up.
:::

## Prefixes

These are by address family, as a session can have more than one:

```php
$session->prefixes['ipv4 unicast']->accepted ?? null;
$session->prefixes['ipv6 unicast']->received ?? null;       // before any filters
$session->prefixes['ipv6 unicast']->advertised ?? null;
```

The standard MIB does not have these, and so they need one of the vendors below.

### Limits

If the device's config has a limit on how many prefixes a peer can send, going over it usually shuts the session down. `percentOfLimit` is
how close it is:

```php
foreach ($router->bgp->sessions ?? [] as $session) {
    foreach ($session->prefixes as $family => $prefixes) {
        if ($prefixes->percentOfLimit >= 80) {
            echo "AS{$session->as} has used {$prefixes->percentOfLimit}% of {$prefixes->limit}\n";
        }
    }
}
```

There are also `limit`, and `warnAt` which is the percentage that the device itself warns at. All of these are `null` if there is no limit.
[`problems()`](/monitoring/problems) has any session which has reached `warnAt`, or 80% if there is none.

Only Arista, Cisco and Huawei say what their limits are, and for Arista this is only over SNMP.

## Finding a session

`sessions` is a [collection](/introduction/how-it-works#collections), and so its filters can be chained:

```php
$router->bgp?->sessions->withAs(64501)->ipv6();
```

| Filter | |
|---|---|
| `established()` | |
| `down()` | Not established, but not shut down in the config either |
| `withAs()` | With peers in any of these |
| `ipv4()`, `ipv6()` | By the peer's address, whichever prefixes it is for |

It is by the peer's address. As the same address can be in more than one routing instance, those which are not in the
default one have its name after the address:

```php
$router->bgp->sessions['192.0.2.1'] ?? null;
$router->bgp->sessions['192.0.2.1 customers'] ?? null;
```

## IPv6

The standard MIB for BGP only has IPv4 peers. We have IPv6 for Arista, Cisco, Huawei, Juniper and Nokia SR OS, which have their own.
From any other vendor, **IPv6 sessions will be missing** rather than shown as down.
