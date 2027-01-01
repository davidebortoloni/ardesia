<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

use Ardesia\Database\Grammar\Grammar;
use Closure;

/**
 * One condition, kept as the function that writes it.
 */
final readonly class Condition implements Expression
{
    /** @param Closure(Grammar, Bindings): string $write */
    public function __construct(private Closure $write)
    {
    }

    public function toSql(Grammar $grammar, Bindings $bindings): string
    {
        return ($this->write)($grammar, $bindings);
    }
}
