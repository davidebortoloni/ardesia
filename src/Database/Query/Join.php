<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

final class Join extends Conditions
{
    public function __construct(public readonly string $type, public readonly string $table)
    {
    }

    public function on(string $first, string $operator, string $second): self
    {
        return $this->whereColumn($first, $operator, $second);
    }
}
