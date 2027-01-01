# Stacks and MLAG

There are two ways for a number of switches to work as one.

## Stacks

In a stack, such as Juniper's Virtual Chassis or Cisco's StackWise, they are one device with one config:

```php
foreach ($switch->stack->members ?? [] as $member) {
    echo "{$member->id} is {$member->role?->value}: {$member->model}, {$member->serialNumber}\n";
}
```

`$switch->stack` is `null` if there is only one switch. Each of its `members`, which are by ID, has:

| Property | |
|---|---|
| `id` | |
| `role` | `Primary`, `Backup` or `Member`. Vendors also call the first two master and standby. |
| `isReady` | Whether it is working as part of the stack. Only Cisco says. |
| `status` | Cisco's own word for that, such as `verMismatch` |
| `model`, `serialNumber`, `macAddress`, `osVersion`, `priority` | |

There are also `ports`, which join the switches together. Each has a `name`, `isUp` and, for Juniper, the `member` that it is part of and
`isEnabled`.

::: warning Count the members
A switch which is lost from a Virtual Chassis may not be listed at all, rather than as down. If you know how many there should be, check
`count($switch->stack->members ?? [])`.
:::

## MLAG

With MLAG, which Cisco calls vPC, a pair of switches each have their own config but share some LAGs:

```php
$mlag = $switch->mlag;

foreach ($mlag->interfaces ?? [] as $interface) {
    if ($interface->isPartial()) {
        echo "{$interface->interface?->name} is only up on one switch\n";
    }
}
```

| Property | |
|---|---|
| `domain` | |
| `isPeerUp` | Whether it can reach the other switch |
| `peerAddress` | |
| `peerLink`, `isPeerLinkUp` | The interface which joins the two |
| `isConsistent` | Whether the config of both agrees |
| `interfaces` | The shared LAGs by ID, each with its `interface`, `isUp` and `isPeerUp` |

`$switch->mlag` is `null` if it is not used.

- **Arista** needs [eAPI](/introduction/arista-eapi), as it does not say any of this over SNMP.
- **Cisco** says if a LAG is only up on the other switch, but not if it is only up on this one. So ask both of them. `isPeerUp` is then
  `null`, and so is `peerAddress`.
