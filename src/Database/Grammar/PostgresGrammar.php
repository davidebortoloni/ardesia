<?php

declare(strict_types=1);

namespace Ardesia\Database\Grammar;

final class PostgresGrammar extends Grammar
{
    public function connectionSetup(): array
    {
        return ["SET TIME ZONE 'UTC'"];
    }

    public function lockSql(string $name, int $seconds): array
    {
        $key = crc32($name);

        return ["select pg_advisory_lock({$key})::text", "select pg_advisory_unlock({$key})"];
    }

    public function boolean(bool $value): bool
    {
        return $value;
    }

    public function random(): string
    {
        return 'random()';
    }

    public function contains(string $column, string $place): string
    {
        return "{$this->column($column)}::text ilike {$place}";
    }

    protected function quote(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }

    protected function json(string $column, string $path): string
    {
        $keys = array_map(static fn (string $key): string => "'".str_replace("'", "''", $key)."'", explode('.', $path));
        $last = array_pop($keys);

        return $column.implode('', array_map(static fn (string $key): string => "->{$key}", $keys))."->>{$last}";
    }

    protected function onConflict(array $uniqueBy, array $update): string
    {
        return ConflictClause::write($uniqueBy, $update, $this->name(...));
    }
}
