<?php

declare(strict_types=1);

namespace Parley\Snmp\Discovery;

use Parley\Snmp\Client;
use Parley\Snmp\Mib\MauMib\IfJackEntry;
use Parley\Snmp\Mib\MauMib\IfMauAutoNegEntry;
use Parley\Snmp\Mib\MauMib\IfMauEntry;
use Parley\Snmp\Mib\Table;

/**
 * The tables in MAU-MIB, shared so that each column is only requested once
 *
 * @internal
 */
final readonly class MauTables
{
    /** @var Table<IfMauEntry> */
    public Table $mau;

    /** @var Table<IfJackEntry> */
    public Table $jacks;

    /** @var Table<IfMauAutoNegEntry> */
    public Table $autoNegotiation;

    public function __construct(Client $client)
    {
        $mib = $client->mibs()->mauMib();
        $this->mau = $mib->ifMauTable();
        $this->jacks = $mib->ifJackTable();
        $this->autoNegotiation = $mib->ifMauAutoNegTable();
    }
}
