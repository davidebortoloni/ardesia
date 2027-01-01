<?php

declare(strict_types=1);

namespace Ardesia\Database\Schema;

final readonly class PostgresSchemaGrammar extends SchemaGrammar
{
    public function tablesSql(): string
    {
        return 'select tablename as name from pg_tables where schemaname = current_schema() order by tablename';
    }

    public function columnsSql(string $table): string
    {
        return "select column_name as name from information_schema.columns where table_schema = current_schema() and table_name = {$this->literal($table)} order by ordinal_position";
    }

    public function hasTransactions(): bool
    {
        return true;
    }

    public function create(Table $table): array
    {
        return [...parent::create($table), ...$this->comments($table)];
    }

    public function alter(Table $table): array
    {
        return [...parent::alter($table), ...$this->comments($table)];
    }

    protected function type(Column $column): string
    {
        return match ($column->type) {
            ColumnType::BigInteger => $column->autoIncrement ? 'bigserial primary key' : 'bigint',
            ColumnType::Integer => 'integer',
            ColumnType::SmallInteger => 'smallint',
            ColumnType::Decimal => "decimal({$column->length}, {$column->scale})",
            ColumnType::Double => 'double precision',
            ColumnType::Boolean => 'boolean',
            ColumnType::String => "varchar({$column->length})",
            ColumnType::Char => "char({$column->length})",
            ColumnType::Text, ColumnType::LongText => 'text',
            ColumnType::Json => 'jsonb',
            ColumnType::Uuid => 'uuid',
            ColumnType::Date => 'date',
            ColumnType::Time => 'time(0) without time zone',
            ColumnType::DateTime => "timestamp({$column->length}) without time zone",
            ColumnType::Binary => 'bytea',
        };
    }

    protected function change(Table $table, Column $column): array
    {
        $alter = "alter table {$this->grammar->table($table->name)} alter column {$this->grammar->name($column->name)}";
        $type = $this->type($column);

        return [
            "{$alter} drop default",
            "{$alter} type {$type} using {$this->grammar->name($column->name)}::{$type}",
            $alter.($column->isNullable ? ' drop not null' : ' set not null'),
            ...($column->hasDefault ? ["{$alter} set default {$this->literal($column->default)}"] : []),
        ];
    }

    protected function dropIndex(Table $table, string $index): array
    {
        return ["drop index {$this->grammar->name($index)}"];
    }

    /** @return list<string> */
    private function comments(Table $table): array
    {
        $sql = [];

        foreach ($table->columns as $column) {
            if ($column->comment !== null) {
                $sql[] = "comment on column {$this->grammar->table($table->name)}.{$this->grammar->name($column->name)} is {$this->literal($column->comment)}";
            }
        }

        return $sql;
    }
}
