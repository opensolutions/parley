<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Mib;

use OpenSolutions\Snmp\Transport\Transport;
use OpenSolutions\Snmp\Value;

/**
 * The parent of all generated MIB classes
 */
abstract class Mib
{
    use ConvertsValues;

    final public function __construct(protected readonly Transport $transport)
    {
    }

    protected function value(string $oid): ?Value
    {
        return $this->transport->get(["$oid.0"])["$oid.0"] ?? null;
    }
}
