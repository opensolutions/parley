# Rates and graphs

An interface only counts: it says how many bytes there have been, not how busy it is. For that you need to ask twice:

```php
$before = $client->device()->interface('Ethernet1/1')->counters;
sleep(60);
$after = $client->device()->interface('Ethernet1/1')->counters;

$rates = $after->since($before);

echo "In: {$rates?->inBps} bps, or {$rates?->inUtilisation}%\n";
```

Call `$client->device()` each time, as a device [keeps what it has asked for](/introduction/how-it-works#four-rules).

| Property | |
|---|---|
| `inBps`, `outBps` | Bits per second |
| `inUtilisation`, `outUtilisation` | The percentage of the interface's speed |
| `inPps`, `outPps` | Packets per second: unicast, multicast and broadcast together |
| `inErrors`, `outErrors` | Per second |
| `inDiscards`, `outDiscards` | Per second. Those going out are usually due to congestion. |
| `seconds` | How long this is the average of |

## Keeping counters between requests

You would usually do this from something which runs every few minutes. Counters are only numbers, so you can keep them anywhere. For
example, with Laravel's cache:

```php
foreach ($client->device()->interfaces->physical() as $if) {
    $key = "counters.{$switchId}.{$if->name}";
    $before = Cache::get($key);
    Cache::put($key, $if->counters, now()->addHour());

    $rates = $before === null ? null : $if->counters->since($before);
}
```

Or as JSON:

```php
$json = json_encode($if->counters);

$before = Counters::fromArray(json_decode($json, true));
```

Use the interface's name rather than its `ifIndex`, as that can change when a device restarts.

## When there is no rate

`since()` returns `null` if the two cannot be compared, rather than something wrong:

- the device has restarted in between
- the device says that the interface started counting again
- the other counters are not earlier

A single rate is `null` if the device does not count it, or if someone has cleared that counter. It is also `null` for a device which only
has 32 bit counters, if the interface is fast enough to fill one more than once in the time between. At 1 Gbps that is every 34 seconds.
If a 32 bit counter has started again from zero just once then we allow for it.

So treat `null` as a gap in your graph, and not as zero.

## Storing and drawing them

That is for something else, such as Prometheus, InfluxDB or RRDtool. Most of those can work out rates themselves. If yours does then
give it the counters, such as `$if->inOctets`, rather than these rates.
