# Inventory

`$switch->inventory` is what the device is made of, with the serial number of each part. Use it for support contracts, to have something
replaced, or to find out where a transceiver has gone:

<<< @/examples/inventory.php#all{php}

<<< @/examples/inventory.txt#all{txt}

It is a [collection](/introduction/how-it-works#collections):

<<< @/examples/inventory.php#filter{php}

<<< @/examples/inventory.txt#filter{txt}

| Property | |
|---|---|
| `kind` | `Chassis`, `Module`, `PowerSupply`, `Fan`, `Transceiver` or `Storage` |
| `name` | What it is called, or where it is, in the vendor's own words. For a transceiver, this is its port. |
| `model` | |
| `serialNumber` | |
| `vendor` | |
| `partNumber` | For Juniper and Nokia, which have these as well as models, or instead of them |
| `revision` | Of the hardware |
| `firmware` | |
| `interface` | For a transceiver, the [interface](/interfaces/interfaces) that it is in. If the port is broken out, this is the first of them. |

Only parts which have a serial number are here. Many fans do not. A device which is all one piece can list itself as a chassis, a line
card and more, all with the same serial number, and we only give you that once.

To know whether these are working, see [health](/hardware/health).

## Differences that you can see

- **Juniper**: the `model` of a transceiver is Juniper's part number, such as 740-021309, as that is all that Junos says.
- **Arista**: only [eAPI](/introduction/arista-eapi) has its disk.
