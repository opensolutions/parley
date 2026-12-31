<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * Some of what a device has, such as its interfaces. Filters return a new collection, and so can be chained. For anything else you can
 * use this as an array, or give it to Laravel's collect().
 *
 * @template TKey of array-key
 * @template TValue of object
 * @implements \IteratorAggregate<TKey, TValue>
 * @implements \ArrayAccess<TKey, TValue>
 */
abstract readonly class Collection implements \IteratorAggregate, \ArrayAccess, \Countable
{
    /**
     * @param array<TKey, TValue> $items
     * @internal
     */
    public function __construct(private array $items)
    {
    }

    /**
     * @param callable(TValue, TKey): bool $callback
     */
    public function filter(callable $callback): static
    {
        return new static(array_filter($this->items, $callback, ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param (callable(TValue, TKey): bool)|null $callback
     * @return TValue|null
     */
    public function first(?callable $callback = null): ?object
    {
        foreach ($this->items as $key => $item) {
            if ($callback === null || $callback($item, $key)) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @template T
     * @param callable(TValue, TKey): T $callback
     * @return array<TKey, T> With the same keys
     */
    public function map(callable $callback): array
    {
        $mapped = [];
        foreach ($this->items as $key => $item) {
            $mapped[$key] = $callback($item, $key);
        }

        return $mapped;
    }

    /**
     * One property of each
     *
     * @return list<mixed>
     */
    public function pluck(string $property): array
    {
        return array_values($this->map(fn (object $item) => $item->$property));
    }

    /**
     * @return array<TKey, TValue>
     */
    public function all(): array
    {
        return $this->items;
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function isNotEmpty(): bool
    {
        return $this->items !== [];
    }

    public function count(): int
    {
        return count($this->items);
    }

    /**
     * @return \ArrayIterator<TKey, TValue>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->items[$offset]);
    }

    /**
     * Null if there is none with this key
     *
     * @return TValue|null
     */
    public function offsetGet(mixed $offset): ?object
    {
        return $this->items[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): never
    {
        throw new \LogicException('What a device has cannot be changed here');
    }

    public function offsetUnset(mixed $offset): never
    {
        throw new \LogicException('What a device has cannot be changed here');
    }
}
