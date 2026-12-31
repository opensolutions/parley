# Errors and timeouts

All exceptions extend `ParleyException`. These are in `OpenSolutions\Parley\Exception`:

| Exception | |
|---|---|
| `TimeoutException` | The device did not respond |
| `AuthenticationException` | It rejected the credentials, or they do not have access to what you asked for |
| `NoSuchInterfaceException` | From `$switch->interface()` |

and these are for SNMP, in `OpenSolutions\Parley\Snmp\Exception`:

| Exception | |
|---|---|
| `SnmpException` | Anything else which goes wrong with SNMP |
| `NoSuchRowException` | When you ask a [MIB](/advanced/mibs) for one row |

Those for Arista's eAPI are in `OpenSolutions\Parley\Eapi\Exception`:

| Exception | |
|---|---|
| `EapiException` | Anything else which goes wrong with it, including a certificate which is not trusted |
| `CommandException` | When you use `$client->show()` with a command that the device does not have |

Mistakes in your own code, such as encryption without authentication, are PHP's `InvalidArgumentException`.

::: warning With SNMP, a wrong password can look like a timeout
Devices do not reply at all if the v1 or v2c community, or the v3 encryption passphrase, is wrong. If a device that you can ping
times out, check those first, and then if it allows SNMP from your address.
:::

## Where to catch them

As nothing is requested until you use it, connecting does not fail. The exception comes from the first line that needs an answer:

```php
// fine
$switch = Client::v2c('192.0.2.1', community: 'wrong')->device();

try {
    $name = $switch->name;      // the exception is from here
} catch (TimeoutException $e) {
    // ...
}
```

So put the `try` around where you use the device. It is worth asking for something small, such as the name, before you start.

## How long it takes

The timeout is for each attempt. With the defaults of one second and two retries, a device which is not there takes three seconds.

## Something which is not there

A value that the device does not have is not an error, and is `null`. An interface that does not exist is one, unless you use
`findInterface()`:

<<< @/examples/errors.php#missing{php}

<<< @/examples/errors.txt{txt}
