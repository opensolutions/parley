<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Device;

use OpenSolutions\Snmp\Mib\IanaMauMib;

/**
 * Names for the values of ifMauType, whichever vendor's they are
 *
 * @internal
 */
final class MediaType
{
    private const string IANA = '1.3.6.1.2.1.26.4';

    /** Vendors' own types, many of which are from before there was a standard one */
    private const array VENDORS = [
        // EXTREME-BASE-MIB
        '1.3.6.1.4.1.1916.3.1.1.1' => '1000BaseSX',
        '1.3.6.1.4.1.1916.3.1.1.2' => '1000BaseLX',
        '1.3.6.1.4.1.1916.3.1.1.3' => '1000BaseCX',
        '1.3.6.1.4.1.1916.3.1.1.4' => '1000BaseSXFD',
        '1.3.6.1.4.1.1916.3.1.1.5' => '1000BaseLXFD',
        '1.3.6.1.4.1.1916.3.1.1.6' => '1000BaseCXFD',
        '1.3.6.1.4.1.1916.3.1.1.7' => '1000BaseWDMHD',
        '1.3.6.1.4.1.1916.3.1.1.8' => '1000BaseWDMFD',
        '1.3.6.1.4.1.1916.3.1.1.9' => '1000BaseLX70HD',
        '1.3.6.1.4.1.1916.3.1.1.10' => '1000BaseLX70FD',
        '1.3.6.1.4.1.1916.3.1.1.11' => '1000BaseZXHD',
        '1.3.6.1.4.1.1916.3.1.1.12' => '1000BaseZXFD',
        '1.3.6.1.4.1.1916.3.1.1.13' => '1000BaseLX100HD',
        '1.3.6.1.4.1.1916.3.1.1.14' => '1000BaseLX100FD',
        '1.3.6.1.4.1.1916.3.1.1.15' => '10GBaseCX4',
        '1.3.6.1.4.1.1916.3.1.1.16' => '10GBaseZR',
        '1.3.6.1.4.1.1916.3.1.1.17' => '10GBaseDWDM',
        '1.3.6.1.4.1.1916.3.1.1.18' => '10GBaseCX',
        '1.3.6.1.4.1.1916.3.1.1.19' => '10GBaseT',
        '1.3.6.1.4.1.1916.3.1.1.20' => '40GBaseX',

        // ARISTA-MAU-MIB
        '1.3.6.1.4.1.30065.3.4.1.1' => '10GbaseCR',
        '1.3.6.1.4.1.30065.3.4.1.2' => '10GbaseDwdmER',
        '1.3.6.1.4.1.30065.3.4.1.3' => '40GbaseSR4',
        '1.3.6.1.4.1.30065.3.4.1.4' => '40GbaseLR4',
        '1.3.6.1.4.1.30065.3.4.1.5' => '40GbaseCR4',
        '1.3.6.1.4.1.30065.3.4.1.6' => '10GbaseDwdmZR',
        '1.3.6.1.4.1.30065.3.4.1.7' => '10GbaseCRA',
        '1.3.6.1.4.1.30065.3.4.1.8' => '10GbaseZR',
        '1.3.6.1.4.1.30065.3.4.1.9' => '10GbaseLRL',
        '1.3.6.1.4.1.30065.3.4.1.10' => '100GbaseSR10',
        '1.3.6.1.4.1.30065.3.4.1.11' => '100GbaseLR4',
        '1.3.6.1.4.1.30065.3.4.1.12' => '100GbaseER4',
        '1.3.6.1.4.1.30065.3.4.1.13' => '40GbaseXSR4',
        '1.3.6.1.4.1.30065.3.4.1.14' => '40GbaseAR4',
        '1.3.6.1.4.1.30065.3.4.1.15' => '40GbasePLR4',
        '1.3.6.1.4.1.30065.3.4.1.16' => '40GbasePLRL4',
        '1.3.6.1.4.1.30065.3.4.1.17' => '40GbasePSM4',
        '1.3.6.1.4.1.30065.3.4.1.18' => '40GbaseLRL4',
        '1.3.6.1.4.1.30065.3.4.1.19' => '100GbaseSR4',
        '1.3.6.1.4.1.30065.3.4.1.20' => '40GbaseUniv',
        '1.3.6.1.4.1.30065.3.4.1.21' => '40GbaseER4',
        '1.3.6.1.4.1.30065.3.4.1.22' => '100GbaseXSR10',
        '1.3.6.1.4.1.30065.3.4.1.23' => '10GbaseAR',
        '1.3.6.1.4.1.30065.3.4.1.24' => '100GbaseAR4',
        '1.3.6.1.4.1.30065.3.4.1.25' => '100GbaseCR4',
        '1.3.6.1.4.1.30065.3.4.1.26' => '100GbaseLRL4',
        '1.3.6.1.4.1.30065.3.4.1.27' => '100GDwdmCoherent',
        '1.3.6.1.4.1.30065.3.4.1.28' => '10GbaseDwdmZT',
        '1.3.6.1.4.1.30065.3.4.1.29' => '40GbaseSRBD',
        '1.3.6.1.4.1.30065.3.4.1.30' => '40GbaseSR4D',
        '1.3.6.1.4.1.30065.3.4.1.31' => '100GbasePSM4',
        '1.3.6.1.4.1.30065.3.4.1.32' => '100GbaseCLR4',
        '1.3.6.1.4.1.30065.3.4.1.33' => '100GDwdmCoherentE',
        '1.3.6.1.4.1.30065.3.4.1.35' => '100GbaseCWDM4',
        '1.3.6.1.4.1.30065.3.4.1.36' => '100GEDwdm2',
    ];

    /**
     * @param string $type An OID. Huawei use just the last number of the standard OIDs.
     * @return string|null For example: 10GBASE-LR, 1000BASE-T FD
     */
    public static function name(string $type): ?string
    {
        $oid = ctype_digit($type) ? self::IANA . ".$type" : $type;
        $name = self::VENDORS[$oid] ?? null;

        if ($name === null && str_starts_with($oid, self::IANA . '.') && isset(IanaMauMib::IDENTITIES[$oid])) {
            $name = substr(IanaMauMib::IDENTITIES[$oid], strlen('dot3MauType'));
        }

        return $name === null ? null : self::format($name);
    }

    /**
     * There are many styles. For example: 1000BaseTFD, 10GigBaseLR, 10GbaseLRM, 1000baseT1, 2p5GigT
     */
    private static function format(string $name): string
    {
        if (preg_match('/^([0-9pG]*\d)(?:(G)(?:ig)?)?(?:base|(?<=Gig))(.+?)(HD|FD)?$/i', $name, $m) !== 1) {
            return $name;
        }

        return str_replace('p', '.', $m[1]) . strtoupper($m[2]) . 'BASE' . (ctype_digit($m[3]) ? '' : '-') . strtoupper($m[3]) . (isset($m[4]) ? " $m[4]" : '');
    }
}
