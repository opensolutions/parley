<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Discovery;

use OpenSolutions\Parley\Snmp\Mib\IanaMauMib;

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
        '1.3.6.1.4.1.1916.3.1.1.21' => '100GBaseX',
        '1.3.6.1.4.1.1916.3.1.1.22' => '40GBasePSM4',
        '1.3.6.1.4.1.1916.3.1.1.23' => '100GBaseSR4',
        '1.3.6.1.4.1.1916.3.1.1.24' => '100GBaseCR4',
        '1.3.6.1.4.1.1916.3.1.1.25' => '100GBaseCWDM4',
        '1.3.6.1.4.1.1916.3.1.1.32' => '100GBasePSM4',
        '1.3.6.1.4.1.1916.3.1.1.33' => '100GBaseSWDM4',
        '1.3.6.1.4.1.1916.3.1.1.34' => '25GBaseSR',
        '1.3.6.1.4.1.1916.3.1.1.35' => '25GBaseESR',
        '1.3.6.1.4.1.1916.3.1.1.36' => '25GBaseLR',
        '1.3.6.1.4.1.1916.3.1.1.37' => '25GBaseCR4',
        '1.3.6.1.4.1.1916.3.1.1.38' => '100GBaseCWDM4Lite',
        '1.3.6.1.4.1.1916.3.1.1.39' => '100GBaseBIDI',
        '1.3.6.1.4.1.1916.3.1.1.40' => '10GBaseBX10U',
        '1.3.6.1.4.1.1916.3.1.1.41' => '10GBaseBX10D',
        '1.3.6.1.4.1.1916.3.1.1.42' => '10GBaseBX40U',
        '1.3.6.1.4.1.1916.3.1.1.43' => '10GBaseBX40D',
        '1.3.6.1.4.1.1916.3.1.1.44' => '100GBase4WDM10KM',
        '1.3.6.1.4.1.1916.3.1.1.45' => '100GBase4WDM20KM',
        '1.3.6.1.4.1.1916.3.1.1.46' => '100GBase4WDM40KM',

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
     * From what vendors call transceivers. For example: SFP+-10G-LR, QSFP+-40G-SR4, SFP-LX10, 1000BaseLX SFP
     */
    public static function fromDescription(string $description): ?string
    {
        if (preg_match('/\b(\d+G?base-?\w+)\b/i', $description, $m) === 1) {
            return self::format(str_replace('-', '', $m[1]));
        }

        // those without a speed are 1G
        if (preg_match('/\b[QCX]?S?FP\w*\+?(?:-DD)?-(?:(\d+)G(?:BASE)?-)?([A-Z]+\d*(?:-\d+)?)\b/', $description, $m) === 1) {
            return ($m[1] === '' ? '1000' : "$m[1]G") . "BASE-$m[2]";
        }

        return null;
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
