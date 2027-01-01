<?php

declare(strict_types=1);

namespace Ardesia\Database\Schema;

use Ardesia\Database\Query\Raw;

final readonly class MySqlSchemaGrammar extends SchemaGrammar
{
    public function tablesSql(): string
    {
        return "select table_name as name from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE' order by table_name";
    }

    public function columnsSql(string $table): string
    {
        return "select column_name as name from information_schema.columns where table_schema = database() and table_name = {$this->literal($table)} order by ordinal_position";
    }

    public function hasTransactions(): bool
    {
        return false;
    }

    public function withoutForeignKeys(): array
    {
        return ['set foreign_key_checks = 0', 'set foreign_key_checks = 1'];
    }

    protected function tableOptions(): string
    {
        return ' default character set utf8mb4';
    }

    protected function indexesForeignKeys(): bool
    {
        return true;
    }

    protected function type(Column $column): string
    {
        $type = match ($column->type) {
            ColumnType::BigInteger => 'bigint',
            ColumnType::Integer => 'int',
            ColumnType::SmallInteger => 'smallint',
            ColumnType::Decimal => "decimal({$column->length}, {$column->scale})",
            ColumnType::Double => 'double',
            ColumnType::Boolean => 'tinyint(1)',
            ColumnType::String => "varchar({$column->length})",
            ColumnType::Char => "char({$column->length})",
            ColumnType::Text => 'text',
            ColumnType::LongText => 'longtext',
            ColumnType::Json => 'json',
            ColumnType::Uuid => 'char(36)',
            ColumnType::Date => 'date',
            ColumnType::Time => 'time',
            ColumnType::DateTime => $column->length > 0 ? "datetime({$column->length})" : 'datetime',
            ColumnType::Binary => 'longblob',
        };

        return $type.($column->isUnsigned ? ' unsigned' : '').($column->autoIncrement ? ' not null auto_increment primary key' : '');
    }

    protected function column(Column $column): string
    {
        return parent::column($column).($column->comment === null ? '' : ' comment '.$this->literal($column->comment));
    }

    protected function literal(string|int|float|bool|Raw|null $value): string
    {
        return parent::literal(is_string($value) ? str_replace('\\', '\\\\', $value) : $value);
    }

    protected function change(Table $table, Column $column): array
    {
        return ["alter table {$this->grammar->table($table->name)} modify column {$this->column($column)}"];
    }

    protected function dropIndex(Table $table, string $index): array
    {
        return ["drop index {$this->grammar->name($index)} on {$this->grammar->table($table->name)}"];
    }

    protected function dropForeign(Table $table, string $foreign): array
    {
        return ["alter table {$this->grammar->table($table->name)} drop foreign key {$this->grammar->name($foreign)}"];
    }
}
