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

::: danger Recordings have more in them than you might expect
Descriptions often have customers' names, and a full recording has addresses, serial numbers and more. Do not put one in a public
repository. Our own are [anonymised](./contributing#adding-a-device).
:::

It makes this easier if your own code takes a `Device`, rather than making the connection itself:

```php
use OpenSolutions\Snmp\Network\Device;

final class PortReport
{
    public function __construct(private readonly Device $switch)
    {
    }
}
```

`Device` knows nothing of SNMP, so you can also make one from anything that implements `DeviceSource`. That interface is new and may
change.
