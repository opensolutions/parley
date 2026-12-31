<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Mib;

use OpenSolutions\Parley\Snmp\Transport\Transport;
use OpenSolutions\Parley\Snmp\Value;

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

    /** @var array<array-key, mixed>|null The rows, as keys */
    private ?array $indexes = null;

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

    /**
     * Without any rows which have an index that is not as the MIB says, as some devices have
     *
     * @param string|null $column The rows which have this. It is otherwise those which have the first column, and so a row for which
     *                            a device leaves that out would be missed. For example: state
     * @return \Generator<int|string, T>
     * @internal
     */
    public function valid(?string $column = null): \Generator
    {
        $indexes = $column === null ? [] : $this->column($this->row::COLUMNS[$column]);

        foreach (array_keys($indexes ?: $this->indexes()) as $index) {
            $row = $this->row($index);
            if ($row->hasValidIndex()) {
                yield $index => $row;
            }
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
     * Any column will usually tell us what rows there are
     *
     * @return array<array-key, mixed>
     */
    private function indexes(): array
    {
        if ($this->indexes !== null) {
            return $this->indexes;
        }

        foreach ($this->row::COLUMNS as $name => $oid) {
            $values = $this->column($oid);

            if ($values !== []) {
                return $this->indexes = $values;
            }

            // some devices do not return an index as a column, even if the MIB says that it is one
            if (!isset($this->row::INDEX[$name])) {
                break;
            }
        }

        // either there are no rows or, as a device can leave out any column, just not that one
        $table = isset($oid) ? substr($oid, 0, (int) strrpos($oid, '.')) : '';
        $indexes = [];
        foreach (array_keys($table === '' ? [] : $this->transport->walk($table)) as $instance) {
            [, $index] = explode('.', substr($instance, strlen($table) + 1), 2) + [1 => ''];
            if ($this->index === '' || str_starts_with("$index.", "$this->index.")) {
                $indexes[$index] = true;
            }
        }
        uksort($indexes, version_compare(...));

        return $this->indexes = $indexes;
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
