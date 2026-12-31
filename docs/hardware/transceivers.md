# Transceivers

## Light levels

<<< @/examples/transceivers.php#lanes{php}

<<< @/examples/transceivers.txt#lanes{txt}

`$if->transceiver` is `null` if there is nothing there, or if the device does not say.

| Property | |
|---|---|
| `vendor`, `model`, `serialNumber` | Of the transceiver itself |
| `temperature`, `voltage` | |
| `lanes` | 40G and 100G transceivers usually have four, and others one. Copper has none. |

Each lane has a `number`, `rxPower`, `txPower` and `bias`, which is the current that the laser is using.

::: tip This can be slow
Many devices can only give us the readings of every transceiver at once. That is only done once, so looking at all of them takes no
longer than looking at one.
:::

## Readings

Each reading has a `value` and a `unit`: dBm for light, C, V and mA. As a string, it is both.

Most vendors also give the transceiver's own limits, as `lowAlarm`, `lowWarning`, `highWarning` and `highAlarm`. The `status` is how
the reading compares with those: `Ok`, `Warning` or `Alarm`. It is `null` if there are no limits.

So, to find everything which needs attention:

<<< @/examples/transceivers.php#problems{php}

<<< @/examples/transceivers.txt#problems{txt}

No light is about -40 dBm (`Reading::NO_LIGHT`). Some devices give a little less.

## Media

`$if->media` is the type of port, for transceivers and fixed ports:

| Property | |
|---|---|
| `type` | 10GBASE-LR, whichever way the vendor writes it |
| `rawType` | What the device said, for a type that we do not know |
| `status`, `available`, `jack` | |
| `autoNegotiationSupported`, `autoNegotiationEnabled` | |

All but the first two need the device to support MAU-MIB. See [vendors](/reference/vendors#what-each-supports).

`$if->canHaveTransceiver` is `true` for a slot, even if it is empty. It is `null` if we cannot tell, as many devices do not list their
empty slots.
