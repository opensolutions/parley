<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Network\ConfigChange;
use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Mib\AristaConfigManMib\ConfigHistoryEventMedium;
use OpenSolutions\Parley\Snmp\Mib\CiscoConfigManMib;
use OpenSolutions\Parley\Snmp\Mib\JuniperCfgmgmtMib;

/**
 * There is no standard MIB for this
 *
 * @internal
 */
final class ConfigChanges
{
    /** Loading the config is a change too. In hundredths of a second. */
    private const int STARTING = 300_00;

    public static function last(Client $client, Discoverer $discoverer): ?ConfigChange
    {
        return match (true) {
            $discoverer->isFrom(Discoverer::JUNIPER) => self::juniper($client, $discoverer),
            $discoverer->isFrom(Discoverer::ARISTA) => self::arista($client, $discoverer),
            $discoverer->isFrom(Discoverer::CISCO) => self::cisco($client, $discoverer),
            default => null,
        };
    }

    private static function juniper(Client $client, Discoverer $discoverer): ?ConfigChange
    {
        $mib = new JuniperCfgmgmtMib($client->fetch(JuniperCfgmgmtMib::OBJECTS));
        $time = $discoverer->time($mib->jnxCmCfgChgLatestTime());
        $user = Hardware::text($mib->jnxCmCfgChgLatestUser());

        // a commit also saves it
        return $time === null && $user === null ? null : new ConfigChange($time, $user, true);
    }

    private static function arista(Client $client, Discoverer $discoverer): ?ConfigChange
    {
        $mib = $client->mibs()->aristaConfigManMib();
        $changed = $mib->aristaCmdHistoryRunningLastChanged();
        if ($changed === null) {
            return null;
        }

        // the list of events can be missing the latest, and so if there is no later save then we do not know
        $isSaved = null;
        foreach ($mib->aristaCmdHistoryEventTable()->valid('time') as $event) {
            if (
                $event->configSource === ConfigHistoryEventMedium::running
                && $event->configDestination === ConfigHistoryEventMedium::startup
                && $event->time?->ticks >= $changed->ticks
            ) {
                $isSaved = true;
            }
        }

        return new ConfigChange($discoverer->time($changed), null, $isSaved);
    }

    private static function cisco(Client $client, Discoverer $discoverer): ?ConfigChange
    {
        $mib = new CiscoConfigManMib($client->fetch(CiscoConfigManMib::OBJECTS));
        $changed = $mib->ccmHistoryRunningLastChanged();
        $saved = $mib->ccmHistoryRunningLastSaved();

        if ($changed === null) {
            return null;
        }

        return new ConfigChange($discoverer->time($changed), null, match (true) {
            $saved === null => null,
            $changed->ticks <= $saved->ticks, $changed->ticks < self::STARTING => true,
            default => false,
        });
    }
}
