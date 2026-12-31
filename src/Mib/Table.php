<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Mib;

use OpenSolutions\Snmp\Transport\Transport;
use OpenSolutions\Snmp\Value;

/**
 * The rows of a table.
 *
 * Each column is fetched, for all rows, the first time it is used. It is then kept for the life of this object. So:
 *
 * - only the columns you use are requested from the device;
 * - for up to date values, just get the table again.
 *
 * @template T of Row
 * @implements \IteratorAggregate<int|string, T>
 */
final class Table implements \IteratorAggregate, \Countable, ValueSource
{
    /** @var array<string, array<array-key, Value>> Values by column and then index */
    private array $columns = [];

    /**
     * @param class-string<T> $row
     * @param string $index Only rows with an index starting with this
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly string $row,
        private readonly string $index = '',
    ) {
    }

    /**
     * A row whether or not it exists. If not, its values will all be null.
     *
     * @return T
     * @internal
     */
    public function row(int|string $index): Row
    {
        return new $this->row($this, (string) $index);
    }

    /**
     * @return \Generator<int|string, T> By index. For example, the interfaces table is by ifIndex.
     */
    public function getIterator(): \Generator
    {
        foreach (array_keys($this->indexes()) as $index) {
            yield $index => $this->row($index);
        }
    }

    public function count(): int
    {
        return count($this->indexes());
    }

    /** @internal */
    public function value(string $column, string $index): ?Value
    {
        return $this->column($column)[$index] ?? null;
    }

    /**
     * Any readable column will tell us what rows there are
     *
     * @return array<array-key, Value>
     */
    private function indexes(): array
    {
        foreach ($this->row::COLUMNS as $name => $oid) {
            $values = $this->column($oid);

            // some devices do not return an index as a column, even if the MIB says that it is one
            if ($values !== [] || !isset($this->row::INDEX[$name])) {
                return $values;
            }
        }

        return [];
    }

    /**
     * @return array<array-key, Value>
     */
    private function column(string $oid): array
    {
        if (!isset($this->columns[$oid])) {
            $values = [];
            foreach ($this->transport->walk($this->index === '' ? $oid : "$oid.$this->index") as $instance => $value) {
                $values[substr($instance, strlen($oid) + 1)] = $value;
            }
            $this->columns[$oid] = $values;
        }

        return $this->columns[$oid];
    }
}
