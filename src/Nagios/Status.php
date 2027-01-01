<?php

declare(strict_types=1);

namespace Parley\Nagios;

use Parley\Network\Severity;

/**
 * The states that Nagios has for a service. Each is the exit code of the command.
 */
enum Status: int
{
    case Ok = 0;
    case Warning = 1;
    case Critical = 2;
    case Unknown = 3;

    public static function of(Severity $severity): self
    {
        return $severity === Severity::Critical ? self::Critical : self::Warning;
    }

    public static function compare(float $value, ?Range $warning, ?Range $critical): self
    {
        return match (true) {
            $critical?->alertsFor($value) === true => self::Critical,
            $warning?->alertsFor($value) === true => self::Warning,
            default => self::Ok,
        };
    }

    /**
     * Whichever is worse. Something which is known to be wrong is worse than something that we could not find out.
     */
    public function worst(self $other): self
    {
        return $other->rank() > $this->rank() ? $other : $this;
    }

    public function rank(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Unknown => 1,
            self::Warning => 2,
            self::Critical => 3,
        };
    }

    public function label(): string
    {
        return strtoupper($this->name);
    }
}
