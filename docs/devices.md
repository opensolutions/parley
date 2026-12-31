# Devices

`$client->device()` is where everything starts:

<<< ./examples/device.php#example{php}

<<< ./examples/device.txt{txt}

## System

`$switch->system` is what someone has configured the device to say about itself, and how long it has been up.

| Property | |
|---|---|
| `name` | Also available as `$switch->name` |
| `description` | Often a long string with the model and version, in the vendor's own format |
| `uptime` | In seconds |
| `contact` | |
| `location` | |

::: tip The uptime wraps
This is really how long the SNMP agent has been running, and goes back to zero after about 497 days. `$client->engine()->time` lasts
for 68 years, and `$client->engine()->boots` is how many times the agent has started.
:::

## Platform

`$switch->platform` is what the device is.

| Property | Example |
|---|---|
| `vendor` | Juniper Networks |
| `model` | EX4600-40F |
| `os` | JUNOS |
| `osVersion` | 20.4R3.8 |
| `osDate` | When that version was built, as a `DateTimeImmutable`. Not all devices say. |
| `serialNumber` | |

The [vendors](./vendors) page has those that we know.

## Interfaces

| | |
|---|---|
| `$switch->interfaces` | All of them. See [interfaces](./interfaces). |
| `$switch->interface('Gi0/1')` | One of them, by name or ifIndex |
| `$switch->findInterface('Gi0/1')` | The same, but `null` if there is no such interface |
| `$switch->lags` | See [LAGs](./lags) |
