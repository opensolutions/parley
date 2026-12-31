# Moving from OSS_SNMP

This library replaces [OSS_SNMP](https://github.com/opensolutions/OSS_SNMP), but is not compatible with it. They have different
namespaces, so you can have both installed and move a piece at a time.

## What is different

- **You ask about an interface, not a MIB.** Rather than an array of names, another of statuses and another of speeds, each interface
  has all of its own.
- **Vendors look the same.** Most code which checks the vendor can go.
- **Something missing is `null`** rather than an exception.
- **There is no cache between requests.** A `Device` keeps what it has asked for, for as long as you keep the `Device`.

## Connecting

| OSS_SNMP | Now |
|---|---|
| `new SNMP($ip, $community)` | `Client::v2c($ip, community: $community)` |
| `setSecName()`, `setAuthProtocol()`, etc. | `Client::v3()`. See [connecting](./getting-started#connecting). |
| `setTimeout()`, in microseconds | `timeout:`, in seconds |
| `disableCache()` | `$client->device()` again |
| `OSS_SNMP\Exception` | [`SnmpException`](./errors) |

## Devices

Here, `$host` is the old `SNMP` object, `$client` is the new `Client` and `$switch` is `$client->device()`.

| OSS_SNMP | Now |
|---|---|
| `$host->getPlatform()->getVendor()` | `$switch->platform->vendor` |
| `getModel()`, `getOs()`, `getOsVersion()` | `model`, `os`, `osVersion` |
| `getOsDate()`, `getSerialNumber()` | `osDate`, `serialNumber` |
| `$host->useSystem()->name()` | `$switch->name` |
| `$host->useSystem()->uptime()` | `$switch->system->uptime` ⚠️ in seconds, not hundredths |
| `$host->useSNMP_Engine()->boots()`, `time()` | `$client->engine()->boots`, `time` |

## Interfaces

| `$host->useIface()->` | `$if->` |
|---|---|
| `names()`, `descriptions()`, `aliases()` | `name`, `descr`, `alias` |
| `adminStates()`, `operationStates()` | `adminStatus`, `operStatus` ⚠️ enums, not numbers |
| `types()` | `kind`, or `type` for the number |
| `highSpeeds()` | `speed` |
| `mtus()` | `mtu` |
| `physAddresses()` | `macAddress` ⚠️ with colons |
| `lastChanges(true)` | `lastChange` ⚠️ a `DateTimeImmutable`, not a Unix time |
| `hcInOctets()`, `inOctets()` | `inOctets`, which is 64 bit if the device has it |

For an array by ifIndex, as before:

<<< ./examples/moving.php#names{php}

If you have stored the numbers for a status, those are still in the MIB:

<<< ./examples/moving.php#numbers{php}

## LAGs and media

| OSS_SNMP | Now |
|---|---|
| `useLAG()->getLAGPorts()` | `$switch->lags`, each with `members` |
| `useLAG()->portAttachedIds()` | `$if->lag?->ifIndex` |
| `useLAG()->isAggregatePorts()` | `$if->lag !== null` |
| `useMAU()->types()` | `$if->media?->type` ⚠️ 10GBASE-LR, not 10GigBaseLR |
| `useMAU()->states()`, `jackTypes()` | `$if->media?->status`, `jack` |
| `useMAU()->autonegAdminState()` | `$if->media?->autoNegotiationEnabled` |

## Not here yet

- Neighbours (LLDP and CDP), VLANs, MAC address tables, spanning tree, ARP, BGP sessions and hardware health do not have an API of
  their own yet. Some of their [MIBs](./mibs) may be available.
- `findFailedLAGPorts()`
- `set()`

There are no plans for Asterisk, VDSL2 or the routing table. If you need one of them, please
[open an issue](https://github.com/opensolutions/snmp/issues).
