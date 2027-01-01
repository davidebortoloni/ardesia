<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

final class Bindings
{
    /** @var list<mixed> */
    public private(set) array $values = [];

    /** Keeps the value and returns its place in the SQL. */
    public function add(mixed $value): string
    {
        $this->values[] = $value;

        return '?';
    }

    /** @param iterable<mixed> $values */
    public function list(iterable $values): string
    {
        $places = [];

        foreach ($values as $value) {
            $places[] = $this->add($value);
        }

        return implode(', ', $places);
    }
}
