<?php

declare(strict_types=1);

namespace Ardesia\Database\Schema;

/**
 * The description of a table, or of the changes to one.
 */
final class Table
{
    /** @var list<Column> */
    public private(set) array $columns = [];

    /** @var list<array{type: 'primary'|'unique'|'index', columns: non-empty-list<string>, name: string}> */
    public private(set) array $indexes = [];

    /** @var list<string> */
    public private(set) array $droppedColumns = [];

    /** @var list<string> */
    public private(set) array $droppedIndexes = [];

    /** @var list<string> */
    public private(set) array $droppedForeign = [];

    /** @var array<string, string> */
    public private(set) array $renamedColumns = [];

    public function __construct(public readonly string $name)
    {
    }

    /** The usual automatic number that identifies a row. */
    public function id(string $name = 'id'): Column
    {
        return $this->add(new Column($name, ColumnType::BigInteger, autoIncrement: true)->unsigned());
    }

    /** The id of a row in another table: call constrained() on it. */
    public function foreignId(string $name): Column
    {
        return $this->bigInteger($name)->unsigned();
    }

    public function uuid(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::Uuid));
    }

    public function string(string $name, int $length = 255): Column
    {
        return $this->add(new Column($name, ColumnType::String, $length));
    }

    public function char(string $name, int $length): Column
    {
        return $this->add(new Column($name, ColumnType::Char, $length));
    }

    public function text(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::Text));
    }

    public function longText(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::LongText));
    }

    public function integer(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::Integer));
    }

    public function bigInteger(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::BigInteger));
    }

    public function smallInteger(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::SmallInteger));
    }

    /** An exact number, for money and quantities. Arrives in PHP as a string. */
    public function decimal(string $name, int $digits = 10, int $decimals = 2): Column
    {
        return $this->add(new Column($name, ColumnType::Decimal, $digits, $decimals));
    }

    public function double(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::Double));
    }

    public function boolean(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::Boolean));
    }

    public function json(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::Json));
    }

    public function date(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::Date));
    }

    public function time(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::Time));
    }

    /** A moment in time, always in UTC. */
    public function dateTime(string $name, int $precision = 0): Column
    {
        return $this->add(new Column($name, ColumnType::DateTime, $precision));
    }

    public function binary(string $name): Column
    {
        return $this->add(new Column($name, ColumnType::Binary));
    }

    /** created_at and updated_at, kept up to date by the models. */
    public function timestamps(): void
    {
        $this->dateTime('created_at')->useCurrent();
        $this->dateTime('updated_at')->useCurrent();
    }

    /** deleted_at, for the models that hide a row instead of deleting it. */
    public function softDeletes(): void
    {
        $this->dateTime('deleted_at')->nullable();
    }

    /** @param string|non-empty-list<string> $columns */
    public function primary(string|array $columns): void
    {
        $this->addIndex('primary', (array) $columns, null);
    }

    /** @param string|non-empty-list<string> $columns */
    public function unique(string|array $columns, ?string $name = null): void
    {
        $this->addIndex('unique', (array) $columns, $name);
    }

    /** @param string|non-empty-list<string> $columns */
    public function index(string|array $columns, ?string $name = null): void
    {
        $this->addIndex('index', (array) $columns, $name);
    }

    public function dropColumn(string ...$columns): void
    {
        $this->droppedColumns = [...$this->droppedColumns, ...array_values($columns)];
    }

    public function renameColumn(string $from, string $to): void
    {
        $this->renamedColumns[$from] = $to;
    }

    /** @param string|non-empty-list<string> $index the name, or the columns it was made from */
    public function dropIndex(string|array $index): void
    {
        $this->droppedIndexes[] = is_array($index) ? $this->indexName('index', $index) : $index;
    }

    /** @param string|non-empty-list<string> $index the name, or the columns it was made from */
    public function dropUnique(string|array $index): void
    {
        $this->droppedIndexes[] = is_array($index) ? $this->indexName('unique', $index) : $index;
    }

    /** @param string $column the column that points to the other table */
    public function dropForeign(string $column): void
    {
        $this->droppedForeign[] = $this->indexName('foreign', [$column]);
    }

    /** @param non-empty-list<string> $columns */
    public function indexName(string $type, array $columns): string
    {
        $name = strtolower($this->name.'_'.implode('_', $columns).'_'.$type);

        // PostgreSQL cuts names at 63 characters and MySQL refuses more than 64.
        return strlen($name) <= 63 ? $name : substr($name, 0, 54).'_'.substr(hash('sha256', $name), 0, 8);
    }

    private function add(Column $column): Column
    {
        return $this->columns[] = $column;
    }

    /**
     * @param 'primary'|'unique'|'index' $type
     * @param array<array-key, string> $columns
     */
    private function addIndex(string $type, array $columns, ?string $name): void
    {
        /** @var non-empty-list<string> $columns */
        $this->indexes[] = ['type' => $type, 'columns' => $columns, 'name' => $name ?? $this->indexName($type, $columns)];
    }
}
