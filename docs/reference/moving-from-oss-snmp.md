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
| `setSecName()`, `setAuthProtocol()`, etc. | `Client::v3()`. See [connecting](/introduction/getting-started#connecting). |
| `setTimeout()`, in microseconds | `timeout:`, in seconds |
| `disableCache()` | `$client->device()` again |
| `OSS_SNMP\Exception` | [`ParleyException`](/introduction/errors) |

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
| `hcInOctets()`, `inOctets()` | `inOctets`, which is 64 bit if the device has it. See also [rates](/monitoring/rates). |

For an array by ifIndex, as before:

<<< @/examples/moving.php#names{php}

If you have stored the numbers for a status, those are still in the MIB:

<<< @/examples/moving.php#numbers{php}

## LAGs and media

| OSS_SNMP | Now |
|---|---|
| `useLAG()->getLAGPorts()` | `$switch->lags`, each with `members` |
| `useLAG()->portAttachedIds()` | `$if->lag?->ifIndex` |
| `useLAG()->isAggregatePorts()` | `$if->lag !== null` |
| `useLAG()->findFailedLAGPorts()` | `$switch->unattachedLagPorts` |
| `useMAU()->types()` | `$if->media?->type` ⚠️ 10GBASE-LR, not 10GigBaseLR |
| `useMAU()->states()`, `jackTypes()` | `$if->media?->status`, `jack` |
| `useMAU()->autonegAdminState()` | `$if->media?->autoNegotiationEnabled` |

## Everything else

| OSS_SNMP | Now |
|---|---|
| `useLLDP()`, `useCisco_CDP()->neighbours()` | `$if->neighbours`. See [neighbours](/network/neighbours). |
| `useCisco_CDP()->crawl()`, `linkTopology()` | `Topology::discover()`. See [network discovery](/network/topology). |
| `useCisco_VTP()`, `useCisco_VlanMembership()`, `useExtreme_Vlan()` | `$switch->vlans`. See [VLANs](/switching/vlans). |
| `useBridge()->macAddressList()` | `$switch->macTable`. See [MAC addresses](/switching/mac-addresses). |
| `useCisco_RSTP()`, `useCisco_MST()`, `useCisco_SMST()` | `$switch->spanningTree`. See [spanning tree](/switching/spanning-tree). |
| `useIp()`, `useRFC1213()` | `$if->ipAddresses` and `$switch->arpTable`. See [IP addresses](/routing/ip-addresses). |
| `useBGP()` | `$router->bgp`. See [BGP](/routing/bgp). |
| `useExtreme_System_Common()`, `useExtreme_SwMonitor_Cpu()`, `useJuniper()`, etc. | `$switch->health`. See [health](/hardware/health). |
| `useEntity()` | `$client->mibs()->entityMib()` |
| `set()` | `$client->set()`. See [changing a device](/advanced/changing-a-device). |

## What is not here

Asterisk, VDSL2 and the routing table, and there are no plans for them. If you need one, please
[open an issue](https://github.com/opensolutions/parley/issues).
