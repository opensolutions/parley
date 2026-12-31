# LAGs

<<< ./examples/lags.php#example{php}

<<< ./examples/lags.txt{txt}

`$lag->members` is a [collection](./interfaces#many-interfaces), as is `$switch->lags`. Going the other way, `$if->lag` is the LAG that an
interface is a member of, or `null`.

::: warning With LACP, members are those which are attached
A port which is configured to be in a LAG, but which has not joined it, is not one of its members. For now, there is no way to list
those that are missing.
:::

## Differences that you can see

We hide nearly all of how vendors differ here, but not:

- **Extreme**, where a LAG does not have its own interface. It uses that of its first port, and so `$if->lag` of that port is itself. Use
  `isLag()` to check for a LAG.
- **Junos**, where the members are really units such as xe-0/0/15.0. We give you the port, xe-0/0/15.
