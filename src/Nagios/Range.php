<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * A threshold, in the format that Nagios plugins share:
 *
 * - 10: more than 10, or less than 0
 * - 10: with a colon after it, less than 10
 * - ~:10 more than 10, however low it is
 * - 10:20 outside of these
 * - @10:20 inside of these, including both
 *
 * @see https://www.monitoring-plugins.org/doc/guidelines.html#THRESHOLDFORMAT
 */
final readonly class Range implements \Stringable
{
    private function __construct(private string $text, private float $low, private float $high, private bool $isInside)
    {
    }

    public static function parse(string $text): self
    {
        $number = '-?\d+(?:\.\d+)?';
        if (preg_match("/^(@)?(?:(~|$number)?(:))?($number)?$/", $text, $m, PREG_UNMATCHED_AS_NULL) !== 1 || $text === '' || $text === '@' || $text === ':') {
            throw new UsageException("$text is not a range. Use one such as 80, 10: or 10:20.");
        }

        $low = match ($m[2] ?? null) {
            null => 0.0,
            '~' => -INF,
            default => (float) $m[2],
        };
        $high = ($m[4] ?? null) === null ? INF : (float) $m[4];
        if ($low > $high) {
            throw new UsageException("$text is not a range, as the first number is more than the second");
        }

        return new self($text, $low, $high, ($m[1] ?? null) !== null);
    }

    /** Whether this value is a problem */
    public function alertsFor(float $value): bool
    {
        $isWithin = $value >= $this->low && $value <= $this->high;

        return $this->isInside ? $isWithin : !$isWithin;
    }

    public function __toString(): string
    {
        return $this->text;
    }
}
