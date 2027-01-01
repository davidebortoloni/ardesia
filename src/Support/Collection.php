<?php

declare(strict_types=1);

namespace Ardesia\Support;

use ArrayAccess;
use ArrayIterator;
use Closure;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use LogicException;
use Traversable;

/**
 * An immutable list or map. Every method that changes it returns a new one.
 *
 * @template TKey of array-key
 * @template TValue
 *
 * @implements IteratorAggregate<TKey, TValue>
 * @implements ArrayAccess<TKey, TValue>
 */
final readonly class Collection implements ArrayAccess, Countable, IteratorAggregate, JsonSerializable
{
    /** @param array<TKey, TValue> $items */
    public function __construct(private array $items = [])
    {
    }

    /** @return array<TKey, TValue> */
    public function all(): array
    {
        return $this->items;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * @template TDefault
     *
     * @param TDefault $default
     *
     * @return TValue|TDefault
     */
    public function get(int|string $key, mixed $default = null): mixed
    {
        return $this->items[$key] ?? $default;
    }

    /**
     * @param (Closure(TValue, TKey): bool)|null $filter
     *
     * @return TValue|null
     */
    public function first(?Closure $filter = null): mixed
    {
        return $filter === null ? array_first($this->items) : array_find($this->items, $filter);
    }

    /** @return TValue|null */
    public function last(): mixed
    {
        return array_last($this->items);
    }

    /**
     * @template TResult
     *
     * @param Closure(TValue, TKey): TResult $callback
     *
     * @return self<TKey, TResult>
     */
    public function map(Closure $callback): self
    {
        $result = [];

        foreach ($this->items as $key => $item) {
            $result[$key] = $callback($item, $key);
        }

        return new self($result);
    }

    /**
     * @template TResult
     *
     * @param Closure(TValue, TKey): iterable<TResult> $callback
     *
     * @return self<int, TResult>
     */
    public function flatMap(Closure $callback): self
    {
        $result = [];

        foreach ($this->items as $key => $item) {
            foreach ($callback($item, $key) as $inner) {
                $result[] = $inner;
            }
        }

        return new self($result);
    }

    /**
     * @param (Closure(TValue, TKey): bool)|null $callback
     *
     * @return self<TKey, TValue>
     */
    public function filter(?Closure $callback = null): self
    {
        return new self($callback === null ? array_filter($this->items) : array_filter($this->items, $callback, ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param Closure(TValue, TKey): bool $callback
     *
     * @return self<TKey, TValue>
     */
    public function reject(Closure $callback): self
    {
        return $this->filter(static fn (mixed $item, int|string $key): bool => ! $callback($item, $key));
    }

    /**
     * @template TCarry
     *
     * @param Closure(TCarry, TValue): TCarry $callback
     * @param TCarry $initial
     *
     * @return TCarry
     */
    public function reduce(Closure $callback, mixed $initial): mixed
    {
        return array_reduce($this->items, $callback, $initial);
    }

    /** @param Closure(TValue, TKey): mixed $callback */
    public function each(Closure $callback): void
    {
        foreach ($this->items as $key => $item) {
            $callback($item, $key);
        }
    }

    /** @param Closure(TValue, TKey): bool $callback */
    public function any(Closure $callback): bool
    {
        return array_any($this->items, $callback);
    }

    /** @param Closure(TValue, TKey): bool $callback */
    public function every(Closure $callback): bool
    {
        return array_all($this->items, $callback);
    }

    public function contains(mixed $value): bool
    {
        return in_array($value, $this->items, true);
    }

    /**
     * One property or array key of every item.
     *
     * @return self<TKey, mixed>
     */
    public function pluck(string $name): self
    {
        return $this->map(static fn (mixed $item): mixed => self::read($item, $name));
    }

    /**
     * @param (Closure(TValue): array-key)|string $by
     *
     * @return self<array-key, TValue>
     */
    public function keyBy(Closure|string $by): self
    {
        $result = [];

        foreach ($this->items as $item) {
            $result[self::key($item, $by)] = $item;
        }

        return new self($result);
    }

    /**
     * @param (Closure(TValue): array-key)|string $by
     *
     * @return self<array-key, self<int, TValue>>
     */
    public function groupBy(Closure|string $by): self
    {
        $groups = [];

        foreach ($this->items as $item) {
            $groups[self::key($item, $by)][] = $item;
        }

        return new self(array_map(static fn (array $group): self => new self($group), $groups));
    }

    /**
     * @param (Closure(TValue): mixed)|string $by
     *
     * @return self<int, TValue>
     */
    public function sortBy(Closure|string $by, bool $descending = false): self
    {
        $items = array_values($this->items);
        $value = static fn (mixed $item): mixed => $by instanceof Closure ? $by($item) : self::read($item, $by);
        usort($items, static fn (mixed $a, mixed $b): int => $descending ? $value($b) <=> $value($a) : $value($a) <=> $value($b));

        return new self($items);
    }

    /** @return self<int, TValue> */
    public function reverse(): self
    {
        return new self(array_reverse(array_values($this->items)));
    }

    /** @return self<int, TValue> */
    public function unique(): self
    {
        $result = [];

        foreach ($this->items as $item) {
            if (! in_array($item, $result, true)) {
                $result[] = $item;
            }
        }

        return new self($result);
    }

    /** @return self<int, TValue> */
    public function values(): self
    {
        return new self(array_values($this->items));
    }

    /** @return self<int, TKey> */
    public function keys(): self
    {
        return new self(array_keys($this->items));
    }

    /** @return self<TKey, TValue> */
    public function take(int $count): self
    {
        return new self($count < 0 ? array_slice($this->items, $count, null, true) : array_slice($this->items, 0, $count, true));
    }

    /** @return self<TKey, TValue> */
    public function skip(int $count): self
    {
        return new self(array_slice($this->items, $count, null, true));
    }

    /**
     * @param int<1, max> $size
     *
     * @return self<int, self<TKey, TValue>>
     */
    public function chunk(int $size): self
    {
        return new self(array_map(static fn (array $chunk): self => new self($chunk), array_chunk($this->items, $size, true)));
    }

    /**
     * @param Closure(TValue, TKey): bool $callback
     *
     * @return array{self<TKey, TValue>, self<TKey, TValue>} the items that pass, then the others
     */
    public function partition(Closure $callback): array
    {
        return [$this->filter($callback), $this->reject($callback)];
    }

    /** @param (Closure(TValue): (int|float))|string|null $by */
    public function sum(Closure|string|null $by = null): int|float
    {
        $sum = 0;

        foreach ($this->items as $item) {
            $value = match (true) {
                $by === null => $item,
                $by instanceof Closure => $by($item),
                default => self::read($item, $by),
            };
            $sum += is_numeric($value) ? $value + 0 : throw new LogicException('Only numbers can be summed.');
        }

        return $sum;
    }

    /** @param (Closure(TValue): string)|null $callback */
    public function join(string $separator, ?Closure $callback = null): string
    {
        return implode($separator, array_map($callback ?? static fn (mixed $item): string => is_scalar($item) ? (string) $item : '', $this->items));
    }

    /** @return ArrayIterator<TKey, TValue> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->items[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->items[$offset] ?? throw new LogicException("The collection has no item [{$offset}].");
    }

    public function offsetSet(mixed $offset, mixed $value): never
    {
        throw new LogicException('A collection cannot be changed: build a new one.');
    }

    public function offsetUnset(mixed $offset): never
    {
        throw new LogicException('A collection cannot be changed: build a new one.');
    }

    /** @return array<TKey, TValue> */
    public function jsonSerialize(): array
    {
        return $this->items;
    }

    private static function read(mixed $item, string $name): mixed
    {
        return match (true) {
            is_array($item) => $item[$name] ?? null,
            is_object($item) => $item->{$name} ?? null,
            default => null,
        };
    }

    private static function key(mixed $item, Closure|string $by): int|string
    {
        $key = $by instanceof Closure ? $by($item) : self::read($item, $by);

        return is_int($key) || is_string($key) ? $key : throw new LogicException('Items can only be grouped by text or whole numbers.');
    }
}
