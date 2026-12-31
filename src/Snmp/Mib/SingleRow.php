<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Mib;

use OpenSolutions\Parley\Snmp\Exception\NoSuchRowException;
use OpenSolutions\Parley\Snmp\Transport\Transport;
use OpenSolutions\Parley\Snmp\Value;

/**
 * The values of one row, all fetched together
 *
 * @internal
 */
final readonly class SingleRow implements ValueSource
{
    /**
     * @param array<string, Value> $values
     */
    private function __construct(private array $values)
    {
    }

    /**
     * @template T of Row
     * @param class-string<T> $row
     * @param list<int|string> $index
     * @return T
     * @throws NoSuchRowException
     */
    public static function fetch(Transport $transport, string $row, array $index): Row
    {
        $suffix = Index::encode(array_values($row::INDEX), $index);
        $values = $transport->get(array_map(fn (string $oid) => "$oid.$suffix", array_values($row::COLUMNS)));

        if ($values === []) {
            throw new NoSuchRowException(substr((string) strrchr($row, '\\'), 1) . " has no row with index $suffix");
        }

        return new $row(new self($values), $suffix);
    }

    public function value(string $column, string $index): ?Value
    {
        return $this->values["$column.$index"] ?? null;
    }
}
