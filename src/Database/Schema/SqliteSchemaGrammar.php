<?php

declare(strict_types=1);

namespace Ardesia\Database\Schema;

use LogicException;

final readonly class SqliteSchemaGrammar extends SchemaGrammar
{
    public function tablesSql(): string
    {
        return "select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name";
    }

    public function columnsSql(string $table): string
    {
        return "select name from pragma_table_info({$this->literal($table)}) order by cid";
    }

    public function hasTransactions(): bool
    {
        return true;
    }

    public function withoutForeignKeys(): array
    {
        return ['PRAGMA foreign_keys = OFF', 'PRAGMA foreign_keys = ON'];
    }

    protected function type(Column $column): string
    {
        return match ($column->type) {
            ColumnType::BigInteger, ColumnType::Integer, ColumnType::SmallInteger => $column->autoIncrement ? 'integer primary key autoincrement not null' : 'integer',
            ColumnType::Decimal => 'numeric',
            ColumnType::Double => 'double',
            ColumnType::Boolean => 'tinyint(1)',
            ColumnType::String, ColumnType::Char, ColumnType::Uuid => 'varchar',
            ColumnType::Text, ColumnType::LongText, ColumnType::Json => 'text',
            ColumnType::Date => 'date',
            ColumnType::Time => 'time',
            ColumnType::DateTime => 'datetime',
            ColumnType::Binary => 'blob',
        };
    }

    protected function addColumn(Table $table, Column $column): array
    {
        return ["alter table {$this->grammar->table($table->name)} add column {$this->column($column)}{$this->references($column)}"];
    }

    protected function change(Table $table, Column $column): array
    {
        throw new LogicException("SQLite cannot change the column [{$column->name}]: add a new one, copy the values and drop the old one.");
    }

    protected function dropIndex(Table $table, string $index): array
    {
        return ["drop index {$this->grammar->name($index)}"];
    }

    protected function dropForeign(Table $table, string $foreign): array
    {
        throw new LogicException('SQLite cannot drop a foreign key from an existing table.');
    }
}
