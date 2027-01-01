<?php

declare(strict_types=1);

namespace Ardesia\Database\Schema;

use Ardesia\Database\Connection;
use Closure;

/**
 * Creates and changes tables.
 */
final readonly class Schema
{
    private SchemaGrammar $grammar;

    public function __construct(public Connection $connection)
    {
        $this->grammar = $connection->driver()->schemaGrammar();
    }

    /** @param Closure(Table): void $define */
    public function create(string $table, Closure $define): void
    {
        $definition = new Table($table);
        $define($definition);
        $this->run($this->grammar->create($definition));
    }

    /** @param Closure(Table): void $define */
    public function table(string $table, Closure $define): void
    {
        $definition = new Table($table);
        $define($definition);
        $this->run($this->grammar->alter($definition));
    }

    public function rename(string $from, string $to): void
    {
        $this->run([$this->grammar->rename($from, $to)]);
    }

    public function drop(string $table): void
    {
        $this->run([$this->grammar->drop($table, false)]);
    }

    public function dropIfExists(string $table): void
    {
        $this->run([$this->grammar->drop($table, true)]);
    }

    /** Delete every table of this database, whatever created it. */
    public function dropAll(): void
    {
        [$before, $after] = $this->grammar->withoutForeignKeys();
        $cascade = $this->connection->driver() === \Ardesia\Database\Driver::Postgres ? ' cascade' : '';

        $this->run([$before, ...array_map(fn (string $table): string => $this->grammar->drop($table, true).$cascade, $this->tables()), $after]);
    }

    /** @return list<string> */
    public function tables(): array
    {
        /** @var list<string> */
        return array_column($this->connection->select($this->grammar->tablesSql()), 'name');
    }

    public function hasTable(string $table): bool
    {
        return in_array($table, $this->tables(), true);
    }

    /** @return list<string> */
    public function columns(string $table): array
    {
        /** @var list<string> */
        return array_column($this->connection->select($this->grammar->columnsSql($table)), 'name');
    }

    public function hasColumn(string $table, string $column): bool
    {
        return in_array($column, $this->columns($table), true);
    }

    public function hasTransactions(): bool
    {
        return $this->grammar->hasTransactions();
    }

    /** @param list<string> $statements */
    private function run(array $statements): void
    {
        foreach ($statements as $sql) {
            if ($sql !== '') {
                $this->connection->unprepared($sql);
            }
        }
    }
}
