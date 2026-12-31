<?php

declare(strict_types=1);

namespace Parley\Snmp\Mib;

use Parley\Snmp\Transport\Transport;
use Parley\Snmp\Value;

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
