<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Mib;

use OpenSolutions\Parley\Snmp\Exception\SnmpException;
use OpenSolutions\Parley\Snmp\Value;

/**
 * The parent of all generated table rows
 */
abstract class Row
{
    use ConvertsValues;

    /** The OIDs of the readable columns by property name */
    public const array COLUMNS = [];

    /** The types making up the table's index, by property name. See Index. */
    public const array INDEX = [];

    /** @var list<int|string>|null */
    private ?array $indexParts = null;

    final public function __construct(private readonly ValueSource $source, private readonly string $rowIndex)
    {
    }

    /**
     * The value exactly as the device returned it. For example, for an enum value that the MIB does not define.
     *
     * @param string $property For example: operStatus
     */
    public function raw(string $property): int|float|string|null
    {
        $oid = static::COLUMNS[$property] ?? throw new \InvalidArgumentException("No such column: $property");

        return $this->value($oid)?->raw;
    }

    /**
     * The index and all columns. When this row is from a table, this fetches every column of that table.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $values = [];
        foreach (array_keys(static::INDEX + static::COLUMNS) as $property) {
            $values[$property] = $this->$property;
        }

        return $values;
    }

    /**
     * Whether the index is as the MIB says. If not, properties which are part of the index throw an exception.
     *
     * @internal
     */
    public function hasValidIndex(): bool
    {
        try {
            $this->index(0);

            return true;
        } catch (SnmpException) {
            return false;
        }
    }

    protected function value(string $oid): ?Value
    {
        return $this->source->value($oid, $this->rowIndex);
    }

    protected function index(int $position): int|string
    {
        $this->indexParts ??= Index::decode(array_values(static::INDEX), $this->rowIndex);

        return $this->indexParts[$position];
    }
}
