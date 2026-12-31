# What is wrong

`$switch->problems()` looks for everything that we can see is wrong, on any vendor:

<<< @/examples/problems.php#all{php}

<<< @/examples/problems.txt#all{txt}

Each problem has a `kind`, a `severity`, a `description` for a person to read and, if it is about one, the `interface`. They are in a
[collection](/introduction/how-it-works#collections), with the filters `critical()`, `ofKind()` and `onInterface()`:

<<< @/examples/problems.php#filter{php}

<<< @/examples/problems.txt#filter{txt}

## What it looks for

| `ProblemKind::` | | Severity |
|---|---|---|
| `Alarm` | The device has [raised an alarm](/hardware/health#alarms) itself. Juniper only. | As the device says |
| `Hardware` | A [fan or power supply](/hardware/health) has failed, or has a warning | Critical, or a warning |
| `Temperature` | One is outside of the limits that the device has for it | Critical, or a warning |
| `HardwareTable` | One of the [tables in its chips](/hardware/health#hardware-tables) is at least 80% full. Arista only. | Critical from 95%, or a warning |
| `Transceiver` | Light, temperature, voltage or current is [outside of its limits](/hardware/transceivers#readings), on a port which is up | Critical, or a warning |
| `ErrorDisabled` | The device has [disabled a port](/interfaces/interfaces#disabled-by-the-device). Arista and Cisco only. | Critical |
| `Lag` | A port is [not in the LAG that it should be](/interfaces/lags#ports-which-should-be-in-a-lag), is down while part of one, or its LACP is not working | Warning |
| `Duplex` | A port is up at half duplex | Warning |
| `Bgp` | A [session](/routing/bgp) is not established | Critical |

What a device does not say cannot be here, and so if this is empty it means that we found nothing, not that all is well.
[Vendors](/reference/vendors) has what each supports.

## What it leaves out

- **Anything shut down in the device's config**, as that is on purpose.
- **Ports which are down**, unless they are in a LAG. We cannot know if something should be plugged in. If you do, such as from the
  description, look for those yourself:

```php
$down = $switch->interfaces->physical()->enabled()
    ->filter(fn ($if) => !$if->isUp() && $if->alias !== '');
```

- **Errors and dropped packets**, as what matters is whether there are more of them than before. See [rates](/monitoring/rates).

## Using it for alerts

- Compare the `kind` and the interface's name, rather than the `description`, to see if a problem is the same one as last time. A
  description can include a measurement, and we may change the words.
- This asks the device for nearly everything, which can take a while on a big one. Once every few minutes is reasonable.
- A device which does not answer [throws an exception](/introduction/errors), and does not return a problem.
