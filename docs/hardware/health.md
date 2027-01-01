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
| `disks` | See [below](#disks) |
| `alarms` | See [below](#alarms) |
| `tables` | See [below](#hardware-tables) |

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

This is only fans and power supplies. For temperatures, and everything else that is wrong with the device, use
[`$switch->problems()`](/monitoring/problems).

## Disks

A full disk stops a device from saving its config, being upgraded or keeping logs, and nothing may say so until you try:

<<< @/examples/health.php#disks{php}

<<< @/examples/health.txt#disks{txt}

Each has a `name`, `used` and `total` in bytes, and `percentUsed`. Those which nothing can be written to are left out, as they are always
full: Junos has dozens. [`$switch->problems()`](/monitoring/problems) has any which are at least 90% full.

Arista, Juniper and MikroTik have these. So do others which use the standard MIB, but Cisco and Extreme do not.

## Alarms

Juniper switches and routers have a light on the front for alarms, which this is:

```php
foreach ($switch->health->alarms as $alarm) {
    echo "{$alarm->count} {$alarm->severity->value} since {$alarm->since?->format('Y-m-d H:i')}\n";
}
```

A yellow, or minor, alarm is `Severity::Warning` and a red, or major, one is `Severity::Critical`. Junos does not say over SNMP what they
are about: use `show chassis alarms` for that.

## Hardware tables

A switch keeps MAC addresses, routes, access lists, etc. in tables in its chips. If one of these fills up then new entries may not work,
or may be slow, and there is often little else to show why. Arista says how full each is:

<<< @/examples/port-errors.php#tables{php}

<<< @/examples/port-errors.txt#tables{txt}

| Property | |
|---|---|
| `name` | The table, in Arista's own words |
| `feature` | What is using it, or `null` for everything that does |
| `part` | Which chip, if each has its own |
| `used`, `free` | Entries. Features which share a table also share what is free. |
| `percentUsed` | |
| `highest` | The most that have been used at any time |

[`$switch->problems()`](/monitoring/problems) has any which are at least 75% full.
