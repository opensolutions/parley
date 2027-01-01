# LAGs

<<< @/examples/lags.php#example{php}

<<< @/examples/lags.txt{txt}

`$lag->members` is a [collection](/interfaces/interfaces#many-interfaces), as is `$switch->lags`. Going the other way, `$if->lag` is the LAG that an
interface is a member of, or `null`.

::: warning With LACP, members are those which are attached
A port which is configured to be in a LAG, but which has not joined it, is not one of its members.
:::

## Ports which should be in a LAG

A LAG which has lost a member is still up, and so is easy to miss. This has the ports which are set up for LACP but are not in a LAG:

```php
foreach ($switch->unattachedLagPorts as $if) {
    echo "{$if->name} should be in a LAG: {$if->alias}\n";
}
```

They could be down, or the other end might not be set up for it. This only works with LACP, and not on Extreme.

`$if->configuredLag` is the LAG that a port is meant to be in, whether or not it is in it now. It is `null` if the device does not say.

## LACP

`$if->lacp` is how a port is getting on with the other end. It is `null` for a port in a static LAG, or in none.

<<< @/examples/port-errors.php#lacp{php}

<<< @/examples/port-errors.txt#lacp{txt}

`ours` is what this end says and `theirs` is what the other end last said. Each has:

| Property | |
|---|---|
| `isActive` | It starts the conversation. At least one end has to. |
| `isFast` | It asks to hear from the other end every second, rather than every 30 seconds |
| `isSynchronised` | It has put the port in the right LAG |
| `isCollecting`, `isDistributing` | It is accepting, and sending, packets |
| `isDefaulted` | It has heard nothing from the other end |
| `isExpired` | It has stopped hearing from the other end |

`isWorking()` is whether both ends are using the port. There are also `partner`, which is the MAC address of the other end, `partnerKey`,
`partnerPort`, `pdusReceived` and `pdusSent`.

## Differences that you can see

We hide nearly all of how vendors differ here, but not:

- **Extreme**, where a LAG does not have its own interface. It uses that of its first port, and so `$if->lag` of that port is itself. Use
  `isLag()` to check for a LAG.
- **Junos**, where the members are really units such as xe-0/0/15.0. We give you the port, xe-0/0/15.
