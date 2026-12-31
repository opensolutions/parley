# Testing your application

You do not need a device, or the SNMP extension, to test code which uses this library. Record a device once:

```sh
snmpwalk -v2c -c <community> -m '' -Onx <host> .1.3.6.1 > switch.txt
```

and then use the recording in place of a connection:

```php
$switch = Client::replay(__DIR__ . '/switch.txt')->device();
```

Everything else is the same. The options matter: `-m ''` and `-Onx` stop `snmpwalk` from changing the values.

With Cisco, MAC addresses and spanning tree are separate for each VLAN. If you need those, record `.1.3.6.1.2.1.17` for each one, with the
community as in `public@10`, to a file beside the first called `switch@10.txt`. `Client::replay()` finds them by itself.

With [Arista's eAPI](/introduction/arista-eapi), a recording is a directory with a file for the output of each command, such as
`show-version.json` for `show version | json`:

```php
$switch = Client::replay(__DIR__ . '/switch1')->device();
```

::: danger Recordings have more in them than you might expect
Descriptions often have customers' names, and a full recording has addresses, serial numbers and more. Do not put one in a public
repository. Our own are [anonymised](/reference/contributing#adding-a-device).
:::

It makes this easier if your own code takes a `Device`, rather than making the connection itself:

```php
use OpenSolutions\Parley\Network\Device;

final class PortReport
{
    public function __construct(private readonly Device $switch)
    {
    }
}
```

`Device` knows nothing of SNMP or eAPI, so you can also make one from anything that implements `DeviceSource`. That interface is new and may
change.
