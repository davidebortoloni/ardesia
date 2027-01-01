<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

use Ardesia\Database\Grammar\Grammar;

/**
 * SQL written by hand. Never build it from user input: use ? and the bindings.
 */
final readonly class Raw implements Expression
{
    /** @param list<mixed> $bindings */
    public function __construct(public string $sql, public array $bindings = [])
    {
    }

    public function toSql(Grammar $grammar, Bindings $bindings): string
    {
        foreach ($this->bindings as $value) {
            $bindings->add($value);
        }

        return $this->sql;
    }
}
