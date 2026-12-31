<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * What an interface has counted so far, all as of one time. To get rates, compare two of these:
 *
 *     $rates = $interface->counters->since($earlier);
 *
 * These are only numbers, so you can keep one between requests: with serialize(), in a cache, or with json_encode() and then
 * fromArray(). Those over PHP_INT_MAX are numeric strings.
 */
final readonly class Counters
{
    /** How far apart in seconds two calculations of when a device started can be, given that it takes time to answer */
    private const int TOLERANCE = 10;

    /** After this many seconds, what SNMP says is the uptime starts again from zero */
    private const float UPTIME_WRAP = 2 ** 32 / 100;

    /**
     * @param float $time When these were requested, as a Unix time
     * @param float|null $startedAt When the device started, as a Unix time, as it then counts from zero
     * @param int|null $resets A number which changes if the interface has started counting again for any other reason
     * @param int|null $speed In Mbps
     * @param bool $is64Bit Whether the bytes and packets are. If not then they start again from zero after about 4 billion.
     */
    public function __construct(
        public float $time,
        public ?float $startedAt = null,
        public ?int $resets = null,
        public ?int $speed = null,
        public bool $is64Bit = true,
        public int|string|null $inOctets = null,
        public int|string|null $outOctets = null,
        public int|string|null $inUnicastPackets = null,
        public int|string|null $outUnicastPackets = null,
        public int|string|null $inMulticastPackets = null,
        public int|string|null $outMulticastPackets = null,
        public int|string|null $inBroadcastPackets = null,
        public int|string|null $outBroadcastPackets = null,
        public int|string|null $inErrors = null,
        public int|string|null $outErrors = null,
        public int|string|null $inDiscards = null,
        public int|string|null $outDiscards = null,
    ) {
    }

    /**
     * @param array<string, mixed> $counters From json_decode() with associative arrays
     */
    public static function fromArray(array $counters): self
    {
        return new self(...$counters);
    }

    /**
     * The average rates between then and now. Null if these cannot be compared, as the device has restarted or its counters have
     * been reset, or if the other is not earlier.
     */
    public function since(self $earlier): ?Rates
    {
        $seconds = $this->time - $earlier->time;
        if ($seconds <= 0 || $this->hasRestartedSince($earlier) || $this->resets !== $earlier->resets) {
            return null;
        }

        $rate = function (int|string|null $then, int|string|null $now, bool $is64Bit = false) use ($seconds): ?float {
            $increase = self::increase($then, $now, $is64Bit);

            return $increase === null ? null : $increase / $seconds;
        };
        $packets = function (string $direction) use ($earlier, $rate): ?float {
            $rates = array_map(
                fn (string $type) => $rate($earlier->{"$direction{$type}Packets"}, $this->{"$direction{$type}Packets"}, $this->is64Bit),
                ['Unicast', 'Multicast', 'Broadcast'],
            );

            return $rates[0] === null ? null : array_sum($rates);
        };

        // a fast enough link can fill a 32 bit counter more than once, and there is then no way to know
        $canCount = $this->is64Bit || ($this->speed ?? 0) * 1_000_000 / 8 * $seconds < 2 ** 32;
        $in = $canCount ? $rate($earlier->inOctets, $this->inOctets, $this->is64Bit) : null;
        $out = $canCount ? $rate($earlier->outOctets, $this->outOctets, $this->is64Bit) : null;
        $used = fn (?float $octets) => $octets === null || !$this->speed ? null : $octets * 8 / ($this->speed * 1_000_000) * 100;

        return new Rates(
            $seconds,
            $in === null ? null : $in * 8,
            $out === null ? null : $out * 8,
            $used($in),
            $used($out),
            $packets('in'),
            $packets('out'),
            $rate($earlier->inErrors, $this->inErrors),
            $rate($earlier->outErrors, $this->outErrors),
            $rate($earlier->inDiscards, $this->inDiscards),
            $rate($earlier->outDiscards, $this->outDiscards),
        );
    }

    private function hasRestartedSince(self $earlier): bool
    {
        if ($this->startedAt === null || $earlier->startedAt === null) {
            return false;
        }
        $difference = abs($this->startedAt - $earlier->startedAt);

        return min($difference, abs($difference - self::UPTIME_WRAP)) > self::TOLERANCE;
    }

    /**
     * Null if we do not know, such as if someone has cleared it
     */
    private static function increase(int|string|null $then, int|string|null $now, bool $is64Bit): int|float|null
    {
        if ($then === null || $now === null) {
            return null;
        }
        $increase = $now - $then;
        if ($increase >= 0) {
            return $increase;
        }

        // one which has been cleared would look like a very big increase
        $wrapped = $increase + 2 ** 32;

        return !$is64Bit && $then < 2 ** 32 && $wrapped < 2 ** 31 ? $wrapped : null;
    }
}
