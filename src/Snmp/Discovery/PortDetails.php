<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\Duplex;
use OpenSolutions\Parley\Network\ErrorDetail;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\AristaIfMib\AristaIfEntry;
use OpenSolutions\Parley\Snmp\Mib\EtherLikeMib\Dot3HCStatsEntry;
use OpenSolutions\Parley\Snmp\Mib\EtherLikeMib\Dot3StatsDuplexStatus;
use OpenSolutions\Parley\Snmp\Mib\EtherLikeMib\Dot3StatsEntry;
use OpenSolutions\Parley\Snmp\Mib\Table;

/**
 * What IF-MIB does not have about ports
 *
 * @internal
 */
final class PortDetails
{
    /** @var Table<Dot3StatsEntry> */
    private readonly Table $ethernet;

    /** @var Table<Dot3HCStatsEntry> The same, in 64 bits. Few have this. */
    private readonly Table $ethernet64;

    /** @var Table<AristaIfEntry>|null */
    private readonly ?Table $arista;

    /** @var array<int, string>|null */
    private ?array $ciscoReasons = null;

    public function __construct(private readonly Client $client, private readonly Discoverer $discoverer)
    {
        $this->ethernet = $client->mibs()->etherLikeMib()->dot3StatsTable();
        $this->ethernet64 = $client->mibs()->etherLikeMib()->dot3HCStatsTable();
        $this->arista = $discoverer->isFrom(Discoverer::ARISTA) ? $client->mibs()->aristaIfMib()->aristaIfTable() : null;
    }

    public function errors(int $ifIndex): ?ErrorDetail
    {
        // Junos repeats those of the port
        if (isset($this->discoverer->parents()[$ifIndex])) {
            return null;
        }

        $row = $this->ethernet->row($ifIndex);
        $row64 = $this->ethernet64->row($ifIndex);
        $counts = [
            $row64->fcsErrors ?? $row->fcsErrors,
            $row64->alignmentErrors ?? $row->alignmentErrors,
            $row64->symbolErrors ?? $row->symbolErrors,
            $row64->frameTooLongs ?? $row->frameTooLongs,
            $row->lateCollisions,
            $row64->internalMacReceiveErrors ?? $row->internalMacReceiveErrors,
            $row64->internalMacTransmitErrors ?? $row->internalMacTransmitErrors,
        ];

        return array_all($counts, fn (int|string|null $count) => $count === null) ? null : new ErrorDetail(...$counts);
    }

    public function duplex(int $ifIndex): ?Duplex
    {
        return isset($this->discoverer->parents()[$ifIndex]) ? null : match ($this->ethernet->row($ifIndex)->duplexStatus) {
            Dot3StatsDuplexStatus::fullDuplex => Duplex::Full,
            Dot3StatsDuplexStatus::halfDuplex => Duplex::Half,
            default => null,
        };
    }

    public function statusChanges(int $ifIndex): ?int
    {
        return $this->arista?->row($ifIndex)->operStatusChanges;
    }

    public function errorDisabledReason(int $ifIndex): ?string
    {
        if ($this->arista !== null) {
            return Hardware::text($this->arista->row($ifIndex)->errDisabledReason);
        }

        return $this->discoverer->isFrom(Discoverer::CISCO) ? $this->ciscoReasons()[$ifIndex] ?? null : null;
    }

    /**
     * @return array<int, string> By ifIndex
     */
    private function ciscoReasons(): array
    {
        if ($this->ciscoReasons === null) {
            $this->ciscoReasons = [];
            foreach ($this->client->mibs()->ciscoErrDisableMib()->cErrDisableIfStatusTable()->valid('cause') as $row) {
                // the others are for just one VLAN of a port
                if ($row->vlanIndex === 0) {
                    $this->ciscoReasons[$row->ifIndex] = $row->cause->name ?? 'an unknown cause';
                }
            }
        }

        return $this->ciscoReasons;
    }
}
