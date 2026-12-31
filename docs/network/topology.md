# Network discovery

Start with one switch, ask it for its [neighbours](/network/neighbours), then ask each of those for theirs, and so on. That is what
`Topology::discover()` does, and what you get is a map of the network.

<<< @/examples/topology.php#discover{php}

<<< @/examples/topology.txt#discover{txt}

You say where to start and, for each neighbour that it finds, how to connect to it.

## Connecting to each one

The second argument is a function which is given a [`Neighbour`](/network/neighbours) and returns a `Device`, or `null` to leave it out.
This is where your credentials go, and where you decide how far to go. In the example, `$connect` is something like this:

```php
use OpenSolutions\Parley\Network\Device;
use OpenSolutions\Parley\Network\Neighbour;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Exception\ParleyException;

$connect = function (Neighbour $neighbour): ?Device {
    if ($neighbour->addresses === []) {
        return null;
    }

    try {
        $device = Client::v2c($neighbour->addresses[0], community: 'public')->device();
        $device->name;      // connecting does not send anything, so ask for something

        return $device;
    } catch (ParleyException) {
        return null;        // it is still in the links, as something that we could not ask
    }
};
```

::: danger Decide which devices to send your credentials to
A neighbour can be anything that someone has plugged in, including a customer's router, and **it chooses its own name, address and
capabilities**. With v2c, the community is sent as it is. So check that the address is one of yours before you connect, and use v3 if
you can.
:::

It is called once for each name, and not for a neighbour which does not send one. If your names are in DNS, you can use `$neighbour->name` in place of the address.

An exception that you do not catch stops everything, and what was found so far is lost.

## What you get

| Property | |
|---|---|
| `devices` | Those which we could ask, including the first, by name. That is without any domain and in lower case. |
| `links` | Each cable, once |

Each link has:

| Property | |
|---|---|
| `from` | The [interface](/interfaces/interfaces) at one end. `$link->from->device` is what it is on. |
| `to` | The interface at the other end. `null` if we could not ask that device, or could not tell which interface it is. |
| `neighbour` | What `from` was told about the other end. This is always there. |

These are the same `Device` and `NetworkInterface` as everywhere else, so you can go straight on to ask, for example, for the light
levels at both ends of every link.

## Drawing it

This makes a diagram for [Mermaid](https://mermaid.js.org), which GitHub and many wikis can show:

<<< @/examples/topology.php#graph{php}

<<< @/examples/topology.txt#graph{txt}

## Limits

- It stops after 1,000 devices. Use the `limit` argument to change that.
- Devices are asked one after another, so a big network takes a while. Each which does not answer takes three seconds with the
  [default timeout](/introduction/errors#how-long-it-takes), so consider a shorter one here.
- It can only find what uses LLDP or CDP.
- Two devices with the same name, other than their domain, are taken to be one.

## Find a MAC address anywhere

With every switch in `$network->devices`, you can [find which port something is plugged in
to](/switching/mac-addresses#find-where-something-is-plugged-in).
