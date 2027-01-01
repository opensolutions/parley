<?php

declare(strict_types=1);

namespace Parley\Network;

use Parley\Exception\AuthenticationException;

/**
 * Looks for what is wrong with a device
 *
 * @internal
 */
final class Problems
{
    /** How full a hardware table is, as a percentage */
    private const int NEARLY_FULL = 75;
    private const int FULL = 90;

    /** Likewise, as a small disk in a switch is often quite full */
    private const int DISK_NEARLY_FULL = 90;
    private const int DISK_FULL = 95;

    /**
     * @param list<ProblemKind> $kinds Only what these need is requested from the device. Empty is all of them.
     */
    public static function find(Device $device, array $kinds = []): ProblemCollection
    {
        // what each looks for, in the order that they are returned
        $finders = [
            [[ProblemKind::Alarm, ProblemKind::Hardware, ProblemKind::Temperature], fn () => self::hardware($device->health)],
            [[ProblemKind::HardwareTable], fn () => self::tables($device->health)],
            [[ProblemKind::Disk], fn () => self::disks($device->health)],
            [[ProblemKind::Stack], fn () => self::stack($device->stack)],
            [[ProblemKind::Mlag], fn () => self::mlag($device->mlag)],
            [[ProblemKind::ErrorDisabled], fn () => self::errorDisabled($device)],
            [[ProblemKind::Duplex, ProblemKind::Transceiver], fn () => self::ports($device)],
            [[ProblemKind::Lag], fn () => self::lags($device)],
            [[ProblemKind::Bgp, ProblemKind::BgpPrefixLimit], fn () => self::bgp($device->bgp)],
            [[ProblemKind::Ospf], fn () => self::ospf($device)],
            [[ProblemKind::Isis], fn () => self::isis($device)],
            [[ProblemKind::Bfd], fn () => self::bfd($device)],
            [[ProblemKind::VirtualRouter], fn () => self::virtualRouterProblems($device)],
        ];

        $problems = [];
        foreach ($finders as [$of, $find]) {
            if ($kinds === [] || array_any($of, fn (ProblemKind $kind) => in_array($kind, $kinds, true))) {
                $problems = [...$problems, ...$find()];
            }
        }
        $problems = new ProblemCollection($problems);

        return $kinds === [] ? $problems : $problems->ofKind(...$kinds);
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
    private static function disks(Health $health): iterable
    {
        foreach ($health->disks as $disk) {
            if ($disk->percentUsed >= self::DISK_NEARLY_FULL) {
                $severity = $disk->percentUsed >= self::DISK_FULL ? Severity::Critical : Severity::Warning;
                yield new Problem(ProblemKind::Disk, $severity, "The disk $disk->name is $disk->percentUsed% full");
            }
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function stack(?Stack $stack): iterable
    {
        foreach ($stack->members ?? [] as $member) {
            if ($member->isReady === false) {
                yield new Problem(ProblemKind::Stack, Severity::Critical, "Stack member $member->id is not ready: $member->status");
            }
        }
        foreach ($stack->ports ?? [] as $port) {
            if ($port->isEnabled === true && !$port->isUp) {
                yield new Problem(ProblemKind::Stack, Severity::Warning, "Stack port $port->name of member $port->member: down");
            }
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function mlag(?Mlag $mlag): iterable
    {
        if ($mlag?->isPeerUp === false) {
            yield new Problem(ProblemKind::Mlag, Severity::Critical, 'MLAG: cannot reach the other switch');
        }
        if ($mlag?->isPeerLinkUp === false) {
            yield new Problem(ProblemKind::Mlag, Severity::Critical, 'MLAG: the link to the other switch is down', $mlag->peerLink);
        }
        if ($mlag?->isConsistent === false) {
            yield new Problem(ProblemKind::Mlag, Severity::Warning, 'MLAG: the config of the two switches does not agree');
        }
        foreach ($mlag->interfaces ?? [] as $interface) {
            if ($interface->isPartial()) {
                $where = $interface->isUp ? 'the other switch' : 'this switch';
                $name = $interface->interface->name ?? "MLAG $interface->id";
                yield new Problem(ProblemKind::Mlag, Severity::Warning, "$name: down on $where", $interface->interface);
            }
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function errorDisabled(Device $device): iterable
    {
        foreach ($device->interfaces as $if) {
            if ($if->errorDisabledReason !== null) {
                yield new Problem(ProblemKind::ErrorDisabled, Severity::Critical, "$if->name: disabled due to $if->errorDisabledReason", $if);
            }
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function ports(Device $device): iterable
    {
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
    }

    /**
     * @return iterable<Problem>
     */
    private static function lags(Device $device): iterable
    {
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
        foreach ($bgp?->sessions->down() ?? [] as $session) {
            $as = $session->as === null ? '' : " (AS$session->as)";
            yield new Problem(ProblemKind::Bgp, Severity::Critical, "BGP session with $session->address$as: {$session->state?->value}");
        }

        foreach ($bgp->sessions ?? [] as $session) {
            foreach ($session->prefixes as $family => $prefixes) {
                $percent = $prefixes->percentOfLimit;
                if ($percent !== null && $percent >= min(100, $prefixes->warnAt ?? self::NEARLY_FULL)) {
                    $severity = $percent >= 100 ? Severity::Critical : Severity::Warning;
                    $as = $session->as === null ? '' : " (AS$session->as)";
                    yield new Problem(
                        ProblemKind::BgpPrefixLimit,
                        $severity,
                        "BGP session with $session->address$as: $percent% of its limit of $prefixes->limit $family prefixes",
                    );
                }
            }
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function ospf(Device $device): iterable
    {
        foreach ($device->ospf?->neighbours->down() ?? [] as $neighbour) {
            $state = "OSPF neighbour $neighbour->routerId: {$neighbour->state?->value}";
            yield new Problem(ProblemKind::Ospf, Severity::Critical, $state, $neighbour->interface);
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function isis(Device $device): iterable
    {
        foreach ($device->isis?->adjacencies->down() ?? [] as $adjacency) {
            $name = $adjacency->name ?? $adjacency->systemId;
            yield new Problem(ProblemKind::Isis, Severity::Critical, "IS-IS adjacency with $name: {$adjacency->state?->value}", $adjacency->interface);
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function bfd(Device $device): iterable
    {
        foreach ($device->bfdSessions->down() as $session) {
            $who = $session->address ?? $session->interface->name ?? 'an unknown device';
            yield new Problem(ProblemKind::Bfd, Severity::Critical, "BFD session with $who: {$session->state?->value}", $session->interface);
        }
    }

    /**
     * @return iterable<Problem>
     */
    private static function virtualRouterProblems(Device $device): iterable
    {
        // one on an interface which is shut down is on purpose
        foreach (self::virtualRouters($device) as $router) {
            if ($router->state === VirtualRouterState::Down && $router->interface?->isEnabled() !== false) {
                $name = $router->interface->name ?? 'an unknown interface';
                yield new Problem(ProblemKind::VirtualRouter, Severity::Warning, "$router->protocol group $router->id on $name: not running", $router->interface);
            }
        }
    }

    /**
     * A device can need us to have more rights for these than for everything else. That is no reason to not have the rest.
     *
     * @return iterable<VirtualRouter>
     */
    private static function virtualRouters(Device $device): iterable
    {
        try {
            return $device->virtualRouters;
        } catch (AuthenticationException) {
            return [];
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
