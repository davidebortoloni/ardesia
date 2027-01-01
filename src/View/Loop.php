<?php

declare(strict_types=1);

namespace Ardesia\View;

use Countable;

/** Where a @foreach has arrived: the $loop of a template. */
final class Loop
{
    /** From zero. */
    public private(set) int $index = -1;

    public int $number { get => $this->index + 1; }

    public bool $first { get => $this->index === 0; }

    public bool $last { get => $this->index + 1 === $this->count; }

    public bool $odd { get => $this->index % 2 === 0; }

    public bool $even { get => $this->index % 2 === 1; }

    /** Null when the list does not know how long it is. */
    public readonly ?int $count;

    /** @param iterable<mixed> $items */
    public function __construct(public readonly iterable $items, public readonly ?self $parent = null)
    {
        $this->count = is_array($items) || $items instanceof Countable ? count($items) : null;
    }

    public function next(): void
    {
        $this->index++;
    }
}
