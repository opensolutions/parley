# Health

`$switch->health` is the state of the hardware:

<<< @/examples/health.php#all{php}

<<< @/examples/health.txt#all{txt}

| Property | Each has |
|---|---|
| `temperatures` | A `name` and a `reading`, which is the same as those of [transceivers](/hardware/transceivers#readings) |
| `fans` | A `name`, a `status` and, if the device says, a `speed` in RPM |
| `powerSupplies` | A `name` and a `status` |
| `processors` | A `name` and a `load`, which is a percentage. It is over the last minute if the device has that. |
| `memory` | A `name`, `used` and `total` in bytes, and `percentUsed` |

Names are the vendor's own. Each of these is an empty list if the device does not say.

## What needs attention

`problems()` has the fans and power supplies which have failed or have a warning:

<<< @/examples/health.php#problems{php}

<<< @/examples/health.txt#problems{txt}

The `status` of a part is `Ok`, `Warning`, `Failed`, `Off` or `Absent`, or `null` if the device does not say.

::: warning Off and absent are not problems
An empty slot for a second power supply is usually on purpose, and so `problems()` leaves it out. If all of your devices should have
two that work, count those which are `HardwareStatus::Ok`.
:::

This also does not include temperatures. If the device has limits for them, use the `status` of the reading.
