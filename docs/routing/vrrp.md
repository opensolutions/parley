# VRRP and HSRP

These let a number of routers share an address, so that one can take over from another. HSRP is Cisco's own.

<<< @/examples/routing.php#vrrp{php}

<<< @/examples/routing.txt#vrrp{txt}

| Property | |
|---|---|
| `id` | The group |
| `protocol` | VRRP or HSRP |
| `state` | `Active` if this router has the addresses, `Backup` if another does, or `Down` if it is not taking part. Or use `isActive()`. |
| `addresses` | Those which are shared |
| `interface` | The [interface](/interfaces/interfaces) that it is on |
| `priority` | |
| `activeAddress` | The real address of the router which has them now |
| `instance` | The VRF, which only Arista's eAPI has. `null` is the default one. |

It is a [collection](/introduction/how-it-works#collections), with the filters `active()`, `backup()` and `onInterface()`.

To check that exactly one router is active, ask all of them:

```php
$active = array_filter($routers, fn ($router) => $router->virtualRouters->active()
    ->first(fn ($vrrp) => $vrrp->id === 10) !== null);

if (count($active) !== 1) {
    echo count($active), " routers are active\n";
}
```

With Arista's eAPI, this needs [more rights than usual](/introduction/arista-eapi#on-the-device).

Arista's VARP is not here. With that, every switch uses the address at the same time.
