# Arista eAPI

Arista's switches and routers have an API of their own, over HTTPS. You can use that instead of SNMP, and what you get is the same
`Device`:

```php
use Parley\Eapi\Client;

$client = Client::https('192.0.2.1', username: 'nms', password: '...');
$switch = $client->device();
```

<<< @/examples/eapi.php#device{php}

<<< @/examples/eapi.txt#device{txt}

So everything else in this guide is the same, and code which takes a `Device` does not need to know which was used.

## On the device

Turn on the API, and add a user which can only look:

```
username nms privilege 1 role network-operator secret ...
!
management api http-commands
   no shutdown
```

We only ever run `show` commands. That user can run all of those that we use but two, as Arista wants more rights for them:

| | Without them |
|---|---|
| `show vrrp` | `$switch->virtualRouters` throws an [`AuthenticationException`](/introduction/errors) |
| `show file systems` | `$switch->health->disks` is empty |

[`problems()`](/monitoring/problems) leaves out both, and has everything else. To have these too, the user needs `privilege 15`. That lets it
change the switch, unless you also give it a role which only allows `show` commands and turn on `aaa authorization commands`.

You need PHP's [curl extension](https://www.php.net/manual/en/book.curl.php), and not the one for SNMP.

## Certificates

A switch's own certificate is not signed by anyone that PHP trusts, and so by default the connection is refused. If you have your own
authority which signs them, give its certificate:

```php
$client = Client::https('switch1.example.com', 'nms', '...', verify: '/etc/ssl/our-authority.pem');
```

Or you can turn the check off:

```php
$client = Client::https('192.0.2.1', 'nms', '...', verify: false);
```

::: danger Without the check, someone could get the password
Anyone who can get in between could pretend to be the switch. Only do this on a management network that you trust.
:::

There are also `port:` and `timeout:`. The timeout is in seconds, is for each command, and is 10 by default.

## Any other command

`show()` gives you the output of any `show` command, as an array:

<<< @/examples/eapi.php#show{php}

<<< @/examples/eapi.txt#show{txt}

## Differences from SNMP

An interface has the same `ifIndex` with both, so you can move from one to the other and keep what you have stored. What is not the same:

| | SNMP | eAPI |
|---|---|---|
| Type of a 400G transceiver | `null` | ✓ |
| BGP address families | Those in the MIB | EVPN too |
| `lastConfigChange` | ✓ | `null` |
| [MLAG](/switching/stacks-mlag#mlag) | `null` for Arista | ✓ |
| [BFD](/routing/ospf-isis-bfd#bfd) | Empty | ✓ |
| The VRF of OSPF, IS-IS and VRRP | `null` | ✓ |
| BGP prefix limits | ✓ | `null` |
| The disk in the [inventory](/hardware/inventory) | Not there | ✓ |
| `contact` and `location` | ✓ | `null` |
| BGP `lastError`, `localAddress`, `routerId` and updates | ✓ | `null` |
| `processors` | One for each | One for all of them, right now rather than over a minute |
| `memory` | Four, including caches | One, which counts caches as free |
| Speed of a fan | Measured | Worked out from a percentage |

Do not compare [counters](/monitoring/rates) from one with those from the other. With eAPI they start again if someone uses
`clear counters`, and with SNMP they do not.
