<?php

declare(strict_types=1);

namespace Parley\Snmp\Mib;

use Parley\Snmp\Value;

/**
 * Where a row gets its values from
 *
 * @internal
 */
interface ValueSource
{
    public function value(string $column, string $index): ?Value;
}
