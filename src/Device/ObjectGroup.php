<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Device;

use OpenSolutions\Snmp\Mib\ConvertsValues;
use OpenSolutions\Snmp\Transport\Transport;
use OpenSolutions\Snmp\Value;

/**
 * Related objects which are all fetched in one request. Any that the device does not have are null.
 *
 * @internal
 */
abstract class ObjectGroup
{
    use ConvertsValues;

    /** @var list<string> The OIDs to request, without the instance */
    protected const array OBJECTS = [];

    /** @var array<string, Value> */
    private readonly array $values;

    final public function __construct(Transport $transport)
    {
        $this->values = $transport->get(array_map(fn (string $oid) => "$oid.0", static::OBJECTS));
    }

    protected function value(string $oid): ?Value
    {
        return $this->values["$oid.0"] ?? null;
    }
}
