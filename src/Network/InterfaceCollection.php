<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * Some of a device's interfaces, by ifIndex. For example:
 *
 *     $switch->interfaces->physical()->up()->pluck('name');
 *
 * Filters return a new collection, and what they check is only requested from the device when they are used. For anything
 * else you can use this as an array, or give it to Laravel's collect().
 *
 * @implements \IteratorAggregate<int, NetworkInterface>
 * @implements \ArrayAccess<int, NetworkInterface>
 */
final readonly class InterfaceCollection implements \IteratorAggregate, \ArrayAccess, \Countable
{
    /**
     * @param array<int, NetworkInterface> $interfaces By ifIndex
     * @internal
     */
    public function __construct(private array $interfaces)
    {
    }

    public function physical(): self
    {
        return $this->ofKind(InterfaceKind::Physical);
    }

    public function lags(): self
    {
        return $this->filter(fn (NetworkInterface $if) => $if->isLag());
    }

    public function subinterfaces(): self
    {
        return $this->ofKind(InterfaceKind::Subinterface);
    }

    public function vlans(): self
    {
        return $this->ofKind(InterfaceKind::Vlan);
    }

    /** Those of any of these kinds. See NetworkInterface::isKind(). */
    public function ofKind(InterfaceKind ...$kinds): self
    {
        return $this->filter(fn (NetworkInterface $if) => $if->isKind(...$kinds));
    }

    /** Those which are working */
    public function up(): self
    {
        return $this->filter(fn (NetworkInterface $if) => $if->isUp());
    }

    /** Those which are not shut down in the device's config, whether or not they are up */
    public function enabled(): self
    {
        return $this->filter(fn (NetworkInterface $if) => $if->isEnabled());
    }

    /**
     * @param callable(NetworkInterface, int): bool $callback Also given the ifIndex
     */
    public function filter(callable $callback): self
    {
        return new self(array_filter($this->interfaces, $callback, ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param (callable(NetworkInterface, int): bool)|null $callback Also given the ifIndex
     */
    public function first(?callable $callback = null): ?NetworkInterface
    {
        foreach ($this->interfaces as $ifIndex => $interface) {
            if ($callback === null || $callback($interface, $ifIndex)) {
                return $interface;
            }
        }

        return null;
    }

    /**
     * @template T
     * @param callable(NetworkInterface, int): T $callback Also given the ifIndex
     * @return array<int, T> By ifIndex
     */
    public function map(callable $callback): array
    {
        $mapped = [];
        foreach ($this->interfaces as $ifIndex => $interface) {
            $mapped[$ifIndex] = $callback($interface, $ifIndex);
        }

        return $mapped;
    }

    /**
     * One property of each interface
     *
     * @return list<mixed>
     */
    public function pluck(string $property): array
    {
        return array_values($this->map(fn (NetworkInterface $if) => $if->$property));
    }

    /**
     * @return array<int, NetworkInterface> By ifIndex
     */
    public function all(): array
    {
        return $this->interfaces;
    }

    public function isEmpty(): bool
    {
        return $this->interfaces === [];
    }

    public function isNotEmpty(): bool
    {
        return $this->interfaces !== [];
    }

    public function count(): int
    {
        return count($this->interfaces);
    }

    /**
     * @return \ArrayIterator<int, NetworkInterface>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->interfaces);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->interfaces[$offset]);
    }

    /** Null if there is none with this ifIndex */
    public function offsetGet(mixed $offset): ?NetworkInterface
    {
        return $this->interfaces[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): never
    {
        throw new \LogicException('The interfaces of a device cannot be changed');
    }

    public function offsetUnset(mixed $offset): never
    {
        throw new \LogicException('The interfaces of a device cannot be changed');
    }
}
