# Using the MIBs

The [device](/hardware/devices) should have what you usually need. For anything else, there is a class for each MIB that we include, with the
names from the MIB:

<<< @/examples/mibs.php#table{php}

<<< @/examples/mibs.txt#table{txt}

Each MIB has:

- **a method for each table**, which you can loop over. The keys are the table's index.
- **a method for one row**, such as `ifEntry(525)`. This throws a `NoSuchRowException` if there is no such row.
- **a method for each single value**, such as `sysObjectID()`.

<<< @/examples/mibs.php#single{php}

<<< @/examples/mibs.txt#single{txt}

`$client->engine()` is the device's SNMP agent, from SNMP-FRAMEWORK-MIB.

The [`Mibs`](https://github.com/opensolutions/parley/blob/main/src/Snmp/Mib/Mibs.php) class lists them all. For some vendors' MIBs, we only
include the tables which are useful.

## Names

The start that all of a table's columns share is left out: `ifOperStatus` is `$row->operStatus`. The columns of ifXTable are with those of
ifTable, as they are about the same interfaces.

## Values

These are real PHP types:

| In the MIB | In PHP |
|---|---|
| A list of names for numbers | An enum. `null` if the device uses a number that the MIB does not have. |
| Counter64 | An integer or, if it is too big for one, a numeric string |
| TimeTicks | An object with `seconds` and `ticks` |
| TruthValue | A boolean |
| DateAndTime | A `DateTimeImmutable` |
| A MAC address | An object which is 00:1b:2c:3d:4e:5f as a string |

`$row->raw('operStatus')` is the value exactly as the device sent it.

## Tables and columns

Looping over a table only requests the columns that you use, each of them once. The method
for one row asks for just that row, and so is quicker if that is all you need.

## Any OID

If we do not have the MIB, you can still request an OID:

<<< @/examples/mibs.php#raw{php}

<<< @/examples/mibs.txt#raw{txt}

`$client->transport->walk($oid)` returns everything below an OID. To change something, see [changing a device](/advanced/changing-a-device).

Please also consider [adding the MIB](/reference/contributing#adding-a-mib).
