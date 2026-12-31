<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Transport;

use OpenSolutions\Parley\Snmp\Value;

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

    /**
     * Either all of these are set or none are
     *
     * @param array<string, Value> $values By OID, including the instance. For example: 1.3.6.1.2.1.1.6.0
     */
    public function set(array $values): void;
}
