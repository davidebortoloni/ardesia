<?php

declare(strict_types=1);

namespace Ardesia\Database\Schema;

use Ardesia\Database\Grammar\Grammar;
use Ardesia\Database\Query\Raw;

/**
 * Writes the definition of tables. What is common stays here.
 */
abstract readonly class SchemaGrammar
{
    public function __construct(protected Grammar $grammar)
    {
    }

    abstract protected function type(Column $column): string;

    /** @return list<string> */
    abstract protected function change(Table $table, Column $column): array;

    /** @return list<string> */
    abstract protected function dropIndex(Table $table, string $index): array;

    abstract public function tablesSql(): string;

    abstract public function columnsSql(string $table): string;

    /** Whether a failed migration can undo its tables with the transaction. */
    abstract public function hasTransactions(): bool;

    /** @return list<string> */
    public function create(Table $table): array
    {
        $lines = array_map($this->column(...), $table->columns);
        $keys = array_values(array_filter($table->columns, static fn (Column $column): bool => $column->isPrimary && ! $column->autoIncrement));

        if ($keys !== []) {
            $lines[] = 'primary key ('.$this->names(array_column($keys, 'name')).')';
        }

        foreach ($table->indexes as $index) {
            if ($index['type'] === 'primary') {
                $lines[] = "primary key ({$this->names($index['columns'])})";
            }
        }

        foreach ($table->columns as $column) {
            if ($column->foreign !== null) {
                $lines[] = $this->foreign($table, $column);
            }
        }

        return ["create table {$this->grammar->table($table->name)} (".implode(', ', $lines).')'.$this->tableOptions(), ...$this->indexes($table)];
    }

    /** @return list<string> */
    public function alter(Table $table): array
    {
        $name = $this->grammar->table($table->name);
        $sql = [];

        foreach ($table->droppedForeign as $foreign) {
            $sql = [...$sql, ...$this->dropForeign($table, $foreign)];
        }

        foreach ($table->droppedIndexes as $index) {
            $sql = [...$sql, ...$this->dropIndex($table, $index)];
        }

        foreach ($table->renamedColumns as $from => $to) {
            $sql[] = "alter table {$name} rename column {$this->grammar->name($from)} to {$this->grammar->name($to)}";
        }

        foreach ($table->droppedColumns as $column) {
            $sql[] = "alter table {$name} drop column {$this->grammar->name($column)}";
        }

        foreach ($table->columns as $column) {
            $sql = [...$sql, ...($column->isChange ? $this->change($table, $column) : $this->addColumn($table, $column))];
        }

        return [...$sql, ...$this->indexes($table)];
    }

    public function drop(string $table, bool $ifExists): string
    {
        return 'drop table '.($ifExists ? 'if exists ' : '').$this->grammar->table($table);
    }

    public function rename(string $from, string $to): string
    {
        return "alter table {$this->grammar->table($from)} rename to {$this->grammar->table($to)}";
    }

    /** @return array{string, string} SQL to run before and after deleting every table */
    public function withoutForeignKeys(): array
    {
        return ['', ''];
    }

    protected function tableOptions(): string
    {
        return '';
    }

    /** @return list<string> */
    protected function addColumn(Table $table, Column $column): array
    {
        $name = $this->grammar->table($table->name);
        $sql = ["alter table {$name} add column {$this->column($column)}"];

        if ($column->foreign !== null) {
            $sql[] = "alter table {$name} add {$this->foreign($table, $column)}";
        }

        return $sql;
    }

    /** @return list<string> */
    protected function dropForeign(Table $table, string $foreign): array
    {
        return ["alter table {$this->grammar->table($table->name)} drop constraint {$this->grammar->name($foreign)}"];
    }

    protected function column(Column $column): string
    {
        return $this->grammar->name($column->name).' '.$this->type($column)
            .($column->autoIncrement ? '' : ($column->isNullable ? ' null' : ' not null'))
            .($column->hasDefault ? ' default '.$this->literal($column->default) : '');
    }

    protected function foreign(Table $table, Column $column): string
    {
        return "constraint {$this->grammar->name($table->indexName('foreign', [$column->name]))} foreign key ({$this->grammar->name($column->name)})".$this->references($column);
    }

    protected function references(Column $column): string
    {
        $foreign = $column->foreign;

        return $foreign === null ? '' : " references {$this->grammar->table($foreign['table'])} ({$this->grammar->name($foreign['column'])}) on delete {$foreign['onDelete']->value}";
    }

    protected function literal(string|int|float|bool|Raw|null $value): string
    {
        return match (true) {
            $value === null => 'null',
            $value instanceof Raw => $value->sql,
            is_bool($value) => var_export($this->grammar->boolean($value), true),
            is_string($value) => "'".str_replace("'", "''", $value)."'",
            default => (string) $value,
        };
    }

    /** MySQL adds an index to every foreign key by itself, the others have to be asked. */
    protected function indexesForeignKeys(): bool
    {
        return false;
    }

    /** @param list<string> $names */
    protected function names(array $names): string
    {
        return implode(', ', array_map($this->grammar->name(...), $names));
    }

    /** @return list<string> */
    private function indexes(Table $table): array
    {
        $sql = [];
        $indexes = array_values(array_filter($table->indexes, static fn (array $index): bool => $index['type'] !== 'primary'));
        $leading = array_map(static fn (array $index): string => $index['columns'][0], $indexes);

        foreach ($table->columns as $column) {
            $foreign = $column->foreign !== null && ! $this->indexesForeignKeys() && ! $column->isPrimary && ! in_array($column->name, $leading, true);

            if ($column->isUnique) {
                $indexes[] = ['type' => 'unique', 'columns' => [$column->name], 'name' => $table->indexName('unique', [$column->name])];
            } elseif ($column->isIndexed || $foreign) {
                $indexes[] = ['type' => 'index', 'columns' => [$column->name], 'name' => $table->indexName('index', [$column->name])];
            }
        }

        foreach ($indexes as $index) {
            $unique = $index['type'] === 'unique' ? 'unique ' : '';
            $sql[] = "create {$unique}index {$this->grammar->name($index['name'])} on {$this->grammar->table($table->name)} ({$this->names($index['columns'])})";
        }

        return $sql;
    }
}
