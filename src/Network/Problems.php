<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * Looks for what is wrong with a device
 *
 * @internal
 */
final class Problems
{
    /** How full a hardware table is, as a percentage */
    private const int NEARLY_FULL = 80;
    private const int FULL = 95;

    /**
     * @return list<Problem>
     */
    public static function find(Device $device): array
    {
        return [
            ...self::hardware($device->health),
            ...self::tables($device->health),
            ...self::interfaces($device),
            ...self::bgp($device->bgp),
        ];
    }

    /**
     * @return iterable<Problem>
     */
    private static function hardware(Health $health): iterable
    {
        foreach ($health->alarms as $alarm) {
            yield new Problem(ProblemKind::Alarm, $alarm->severity, "The device has a {$alarm->severity->value} alarm");
        }

        foreach ($health->problems() as $part) {
            $severity = $part->status === HardwareStatus::Failed ? Severity::Critical : Severity::Warning;
            yield new Problem(ProblemKind::Hardware, $severity, "$part->name: {$part->status?->value}");
        }

        foreach ($health->temperatures as $temperature) {
            $severity = self::severity($temperature->reading);
            if ($severity !== null) {
                yield new Problem(ProblemKind::Temperature, $severity, "$temperature->name: temperature is $temperature->reading");
            }
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function tables(Health $health): iterable
    {
        foreach ($health->tables as $table) {
            if ($table->percentUsed >= self::NEARLY_FULL) {
                $severity = $table->percentUsed >= self::FULL ? Severity::Critical : Severity::Warning;
                $name = implode(' ', array_filter([$table->name, $table->feature, $table->part]));
                yield new Problem(ProblemKind::HardwareTable, $severity, "The hardware table $name is $table->percentUsed% full");
            }
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function interfaces(Device $device): iterable
    {
        foreach ($device->interfaces as $if) {
            if ($if->errorDisabledReason !== null) {
                yield new Problem(ProblemKind::ErrorDisabled, Severity::Critical, "$if->name: disabled due to $if->errorDisabledReason", $if);
            }
        }

        // no light is normal for a port that is down
        foreach ($device->interfaces->physical()->up() as $if) {
            if ($if->duplex === Duplex::Half) {
                yield new Problem(ProblemKind::Duplex, Severity::Warning, "$if->name: half duplex", $if);
            }
            foreach (self::readings($if->transceiver) as $name => $reading) {
                $severity = self::severity($reading);
                if ($severity !== null) {
                    yield new Problem(ProblemKind::Transceiver, $severity, "$if->name: $name is $reading", $if);
                }
            }
        }

        $unattached = $device->unattachedLagPorts->enabled();
        foreach ($unattached as $if) {
            yield new Problem(ProblemKind::Lag, Severity::Warning, "$if->name: should be in a LAG but is not", $if);
        }
        foreach ($device->lags as $lag) {
            foreach ($lag->members->enabled() as $ifIndex => $if) {
                if (isset($unattached[$ifIndex])) {
                    continue;
                }
                if (!$if->isUp()) {
                    yield new Problem(ProblemKind::Lag, Severity::Warning, "$if->name: down, and is part of $lag->name", $if);
                } elseif ($if->lacp?->isWorking() === false) {
                    yield new Problem(ProblemKind::Lag, Severity::Warning, "$if->name: LACP is not working, and it is part of $lag->name", $if);
                }
            }
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function bgp(?Bgp $bgp): iterable
    {
        foreach ($bgp->sessions ?? [] as $session) {
            if ($session->isEnabled !== false && $session->state !== null && !$session->isEstablished()) {
                $as = $session->as === null ? '' : " (AS$session->as)";
                yield new Problem(ProblemKind::Bgp, Severity::Critical, "BGP session with $session->address$as: {$session->state->value}");
            }
        }
    }

    /**
     * @return iterable<string, Reading>
     */
    private static function readings(?Transceiver $transceiver): iterable
    {
        if ($transceiver === null) {
            return;
        }

        $readings = ['temperature' => $transceiver->temperature, 'voltage' => $transceiver->voltage];
        foreach ($transceiver->lanes as $lane) {
            $where = count($transceiver->lanes) > 1 ? " on lane $lane->number" : '';
            // the port is up, and so if this says that there is no light then it cannot measure it
            $readings["light received$where"] = ($lane->rxPower->value ?? 0) <= Reading::NO_LIGHT ? null : $lane->rxPower;
            $readings["light sent$where"] = $lane->txPower;
            $readings["laser current$where"] = $lane->bias;
        }

        yield from array_filter($readings);
    }

    private static function severity(Reading $reading): ?Severity
    {
        return match ($reading->status) {
            ReadingStatus::Alarm => Severity::Critical,
            ReadingStatus::Warning => Severity::Warning,
            default => null,
        };
    }
}
