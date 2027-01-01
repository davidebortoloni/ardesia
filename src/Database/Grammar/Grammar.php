<?php

declare(strict_types=1);

namespace Ardesia\Database\Grammar;

use Ardesia\Database\Query\Bindings;
use Ardesia\Database\Query\Builder;
use Ardesia\Database\Query\Expression;
use Ardesia\Database\Query\Lock;

/**
 * Writes the SQL of one database. What is common stays here.
 *
 * @phpstan-type Row array<string, mixed>
 */
abstract class Grammar
{
    abstract protected function quote(string $name): string;

    abstract protected function json(string $column, string $path): string;

    abstract public function random(): string;

    /**
     * @param non-empty-list<string> $uniqueBy
     * @param list<string> $update
     */
    abstract protected function onConflict(array $uniqueBy, array $update): string;

    /** @return list<string> SQL to run when a connection opens */
    public function connectionSetup(): array
    {
        return [];
    }

    /** @return array{string, string}|null how to take and release a named lock; null when it is not needed */
    public function lockSql(string $name, int $seconds): ?array
    {
        return null;
    }

    public function beginTransaction(): string
    {
        return 'BEGIN';
    }

    public function supportsReturning(): bool
    {
        return true;
    }

    public function boolean(bool $value): int|bool
    {
        return (int) $value;
    }

    public function dateFormat(): string
    {
        return 'Y-m-d H:i:s';
    }

    public function contains(string $column, string $place): string
    {
        return "{$this->column($column)} like {$place} escape '\\'";
    }

    /** One name, without dots: a column, an index, an alias. */
    public function name(string $name): string
    {
        return $name === '*' ? '*' : $this->quote($name);
    }

    /** A column such as name, users.name, users.*, or settings->color inside JSON. */
    public function column(string $column): string
    {
        if (str_contains($column, '->')) {
            [$column, $path] = explode('->', $column, 2);

            return $this->json($this->column($column), str_replace('->', '.', $path));
        }

        return implode('.', array_map($this->name(...), explode('.', $column)));
    }

    /** A table, with an optional alias: "users as u". */
    public function table(string $table): string
    {
        $parts = preg_split('/\s+as\s+/i', $table, 2) ?: [$table];

        return implode(' as ', array_map($this->column(...), $parts));
    }

    public function select(Builder $query, Bindings $bindings): string
    {
        $columns = array_map(fn (string|Expression $column): string => $this->selected($column, $bindings), $query->columns);
        $sql = 'select '.($query->isDistinct ? 'distinct ' : '').($columns === [] ? '*' : implode(', ', $columns));

        if ($query->source instanceof Builder) {
            $sql .= ' from ('.$query->source->toSql($this, $bindings).') as '.$this->name((string) $query->sourceAlias);
        } elseif ($query->source !== null) {
            $sql .= ' from '.$this->table($query->source);
        }

        foreach ($query->joins as $join) {
            $sql .= " {$join->type} join {$this->table($join->table)} on {$join->toSql($this, $bindings)}";
        }

        $sql .= $this->where($query, $bindings);

        if ($query->groups !== []) {
            $sql .= ' group by '.implode(', ', array_map($this->column(...), $query->groups));
        }

        if ($query->having !== null) {
            $sql .= ' having '.$query->having->toSql($this, $bindings);
        }

        foreach ($query->unions as [$type, $union]) {
            $sql .= " {$type} {$union->toSql($this, $bindings)}";
        }

        if ($query->orders !== []) {
            $orders = [];

            foreach ($query->orders as [$column, $direction]) {
                $orders[] = (is_string($column) ? $this->column($column) : $column->toSql($this, $bindings)).' '.$direction->value;
            }

            $sql .= ' order by '.implode(', ', $orders);
        }

        return $sql.$this->limit($query->limit, $query->offset).($query->lock === null ? '' : $this->lock($query->lock));
    }

    /** @param list<Row> $rows */
    public function insert(string $table, array $rows, Bindings $bindings): string
    {
        $columns = array_map($this->name(...), array_keys($rows[0]));
        $values = [];

        foreach ($rows as $row) {
            $values[] = '('.implode(', ', array_map(fn (mixed $value): string => $this->value($value, $bindings), $row)).')';
        }

        return "insert into {$this->table($table)} (".implode(', ', $columns).') values '.implode(', ', $values);
    }

    /** @param list<Row> $rows */
    public function insertOrIgnore(string $table, array $rows, Bindings $bindings): string
    {
        return $this->insert($table, $rows, $bindings).' on conflict do nothing';
    }

    /**
     * @param list<Row> $rows
     * @param non-empty-list<string> $uniqueBy
     * @param list<string> $update
     */
    public function upsert(string $table, array $rows, array $uniqueBy, array $update, Bindings $bindings): string
    {
        return $this->insert($table, $rows, $bindings).' '.$this->onConflict($uniqueBy, $update);
    }

    /** @param Row $values */
    public function update(Builder $query, array $values, Bindings $bindings): string
    {
        $set = [];

        foreach ($values as $column => $value) {
            $set[] = "{$this->name($column)} = {$this->value($value, $bindings)}";
        }

        return "update {$this->table($query->table())} set ".implode(', ', $set).$this->where($query, $bindings);
    }

    public function delete(Builder $query, Bindings $bindings): string
    {
        return "delete from {$this->table($query->table())}{$this->where($query, $bindings)}";
    }

    protected function limit(?int $limit, ?int $offset): string
    {
        return ($limit === null ? '' : " limit {$limit}").($offset === null || $offset === 0 ? '' : " offset {$offset}");
    }

    protected function lock(Lock $lock): string
    {
        return match ($lock) {
            Lock::ForUpdate => ' for update',
            Lock::Shared => ' for share',
            Lock::SkipLocked => ' for update skip locked',
        };
    }

    private function where(Builder $query, Bindings $bindings): string
    {
        return $query->hasConditions() ? ' where '.$query->conditionsToSql($this, $bindings) : '';
    }

    private function selected(string|Expression $column, Bindings $bindings): string
    {
        if ($column instanceof Expression) {
            return $column->toSql($this, $bindings);
        }

        $parts = preg_split('/\s+as\s+/i', $column, 2) ?: [$column];

        return $this->column($parts[0]).(isset($parts[1]) ? ' as '.$this->name($parts[1]) : '');
    }

    private function value(mixed $value, Bindings $bindings): string
    {
        return $value instanceof Expression ? $value->toSql($this, $bindings) : $bindings->add($value);
    }
}
