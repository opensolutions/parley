<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * A measurement and, if the device has them, its limits. All are in the same unit.
 *
 * Some devices have zero, or anything else, for limits that they do not have. Those which contradict each other are null here.
 */
final readonly class Reading implements \Stringable
{
    /** What we use for no light at all, which would otherwise be minus infinity */
    public const float NO_LIGHT = -40.0;

    /** Null if there are no limits */
    public ?ReadingStatus $status;

    public ?float $lowAlarm;
    public ?float $lowWarning;
    public ?float $highWarning;
    public ?float $highAlarm;

    public function __construct(
        public float $value,
        public string $unit,
        ?float $lowAlarm = null,
        ?float $lowWarning = null,
        ?float $highWarning = null,
        ?float $highAlarm = null,
    ) {
        $areInOrder = fn (?float $low, ?float $high) => $low === null || $high === null || $low < $high;
        $areWarningsUsable = $areInOrder($lowWarning, $highWarning);
        // if the warnings are nonsense then the alarms may be too
        $areAlarmsUsable = $areInOrder($lowAlarm, $highAlarm)
            && ($areWarningsUsable || $areInOrder($lowAlarm, $lowWarning) || $lowAlarm === $lowWarning);

        $this->lowAlarm = $lowAlarm = $areAlarmsUsable ? $lowAlarm : null;
        $this->highAlarm = $highAlarm = $areAlarmsUsable ? $highAlarm : null;
        $this->lowWarning = $lowWarning = $areWarningsUsable ? $lowWarning : null;
        $this->highWarning = $highWarning = $areWarningsUsable ? $highWarning : null;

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
