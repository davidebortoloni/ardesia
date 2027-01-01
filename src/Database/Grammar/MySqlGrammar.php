<?php

declare(strict_types=1);

namespace Ardesia\Database\Grammar;

use Ardesia\Database\Query\Bindings;

final class MySqlGrammar extends Grammar
{
    /** Strict mode: a value that does not fit is an error, not a silent cut. Dates are in UTC. */
    public function connectionSetup(): array
    {
        return [
            "SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION', time_zone = '+00:00'",
        ];
    }

    public function lockSql(string $name, int $seconds): array
    {
        $name = "concat(left(database(), 20), '.".substr(hash('sha256', $name), 0, 40)."')";

        return ["select get_lock({$name}, {$seconds})", "select release_lock({$name})"];
    }

    public function supportsReturning(): bool
    {
        return false;
    }

    public function random(): string
    {
        return 'rand()';
    }

    public function contains(string $column, string $place): string
    {
        return "{$this->column($column)} like {$place}";
    }

    public function insertOrIgnore(string $table, array $rows, Bindings $bindings): string
    {
        $first = $this->name((string) array_key_first($rows[0]));

        // "insert ignore" would also hide other errors, such as values that do not fit.
        return $this->insert($table, $rows, $bindings)." on duplicate key update {$first} = {$this->table($table)}.{$first}";
    }

    protected function quote(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    protected function json(string $column, string $path): string
    {
        return "json_unquote(json_extract({$column}, '$.".implode('.', array_map(
            static fn (string $key): string => '"'.addcslashes($key, "\\\"'").'"',
            explode('.', $path),
        ))."'))";
    }

    protected function limit(?int $limit, ?int $offset): string
    {
        // MySQL has no offset without a limit.
        return parent::limit($limit ?? ($offset === null || $offset === 0 ? null : PHP_INT_MAX), $offset);
    }

    protected function onConflict(array $uniqueBy, array $update): string
    {
        $columns = $update === [] ? [$uniqueBy[0]] : $update;

        return 'as new on duplicate key update '.implode(', ', array_map(
            fn (string $column): string => "{$this->name($column)} = `new`.{$this->name($column)}",
            $columns,
        ));
    }
}
