<?php

declare(strict_types=1);

namespace Ardesia\Database\Grammar;

use Closure;

/** The "on conflict" shared by PostgreSQL and SQLite. */
final class ConflictClause
{
    /**
     * @param non-empty-list<string> $uniqueBy
     * @param list<string> $update
     * @param Closure(string): string $name
     */
    public static function write(array $uniqueBy, array $update, Closure $name): string
    {
        $target = 'on conflict ('.implode(', ', array_map($name, $uniqueBy)).')';

        if ($update === []) {
            return "{$target} do nothing";
        }

        return "{$target} do update set ".implode(', ', array_map(
            static fn (string $column): string => "{$name($column)} = excluded.{$name($column)}",
            $update,
        ));
    }
}
