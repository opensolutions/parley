# Changing a device

`set()` is the only thing in this library that changes a device. Everything else just reads.

```php
use OpenSolutions\Parley\Snmp\Mib\Snmpv2Mib;

$client->set([
    Snmpv2Mib::OBJECTS['sysContact'] . '.0' => 'noc@example.com',
    Snmpv2Mib::OBJECTS['sysLocation'] . '.0' => 'Dublin',
]);
```

The keys are OIDs without a leading dot. Each needs its instance: `.0` for a single value or, in a table, the index of the row.

Integers and strings are sent as INTEGER and OCTET STRING. For any other type, say which it is:

```php
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;

$client->set([$oid => new Value(ValueType::IpAddress, '192.0.2.1')]);
```

You can set at most 20 values together. **Either all of them are set or none are.** If not, it throws an
[`SnmpException`](/introduction/errors), including for an object which does not exist.

::: warning
- The device has to allow it. Most only allow reading, and need a different community or user to write.
- It is usually the running config that this changes, so it can be lost when the device restarts.
- A `Device` that you already have keeps its old values. Call `$client->device()` again.
:::
