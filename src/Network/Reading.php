<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * A measurement and, if the device has them, its limits. All are in the same unit.
 */
final readonly class Reading implements \Stringable
{
    /** What we use for no light at all, which would otherwise be minus infinity */
    public const float NO_LIGHT = -40.0;

    /** Null if there are no limits */
    public ?ReadingStatus $status;

    public function __construct(
        public float $value,
        public string $unit,
        public ?float $lowAlarm = null,
        public ?float $lowWarning = null,
        public ?float $highWarning = null,
        public ?float $highAlarm = null,
    ) {
        $this->status = match (true) {
            ($lowAlarm ?? $lowWarning ?? $highWarning ?? $highAlarm) === null => null,
            $lowAlarm !== null && $value <= $lowAlarm, $highAlarm !== null && $value >= $highAlarm => ReadingStatus::Alarm,
            $lowWarning !== null && $value <= $lowWarning, $highWarning !== null && $value >= $highWarning => ReadingStatus::Warning,
            default => ReadingStatus::Ok,
        };
    }

    /**
     * @return string For example: -3.21 dBm
     */
    public function __toString(): string
    {
        return sprintf('%.2f %s', $this->value, $this->unit);
    }

    /**
     * @internal
     */
    public static function dbm(float $milliwatts): float
    {
        return $milliwatts <= 0 ? self::NO_LIGHT : max(self::NO_LIGHT, round(10 * log10($milliwatts), 2));
    }
}
