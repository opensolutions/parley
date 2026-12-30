<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Transport;

use OpenSolutions\Snmp\Value;

/**
 * How we talk to a device. All OIDs are numeric without a leading dot.
 */
interface Transport
{
    /**
     * @param list<string> $oids
     * @return array<string, Value> By OID. Objects which the device does not have are omitted.
     */
    public function get(array $oids): array;

    /**
     * @return array<string, Value> Everything below the given OID, by OID
     */
    public function walk(string $oid): array;
}
