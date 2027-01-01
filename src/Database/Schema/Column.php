<?php

declare(strict_types=1);

namespace Ardesia\Database\Schema;

use Ardesia\Database\Query\Raw;
use BackedEnum;

final class Column
{
    public private(set) bool $isNullable = false;

    public private(set) bool $isUnsigned = false;

    public private(set) bool $isUnique = false;

    public private(set) bool $isIndexed = false;

    public private(set) bool $isPrimary = false;

    public private(set) bool $isChange = false;

    public private(set) bool $hasDefault = false;

    public private(set) string|int|float|bool|Raw|null $default = null;

    public private(set) ?string $comment = null;

    /** @var array{table: string, column: string, onDelete: OnDelete}|null */
    public private(set) ?array $foreign = null;

    public function __construct(
        public readonly string $name,
        public readonly ColumnType $type,
        public readonly int $length = 0,
        public readonly int $scale = 0,
        public readonly bool $autoIncrement = false,
    ) {
        $this->isPrimary = $autoIncrement;
    }

    public function nullable(bool $nullable = true): self
    {
        $this->isNullable = $nullable;

        return $this;
    }

    public function default(string|int|float|bool|BackedEnum|Raw|null $value): self
    {
        $this->hasDefault = true;
        $this->default = $value instanceof BackedEnum ? $value->value : $value;

        return $this;
    }

    /** The default is the moment the row is inserted. */
    public function useCurrent(): self
    {
        return $this->default(new Raw('current_timestamp'));
    }

    /** MySQL only: the other databases have no unsigned numbers and ignore it. */
    public function unsigned(): self
    {
        $this->isUnsigned = true;

        return $this;
    }

    public function unique(): self
    {
        $this->isUnique = true;

        return $this;
    }

    public function index(): self
    {
        $this->isIndexed = true;

        return $this;
    }

    public function primary(): self
    {
        $this->isPrimary = true;

        return $this;
    }

    public function comment(string $comment): self
    {
        $this->comment = $comment;

        return $this;
    }

    /** Point to a row of another table. Without a name, author_id points to "authors". */
    public function constrained(?string $table = null, string $column = 'id', OnDelete $onDelete = OnDelete::Restrict): self
    {
        $this->foreign = [
            'table' => $table ?? \Ardesia\Support\Str::plural((string) preg_replace('/_id$/', '', $this->name)),
            'column' => $column,
            'onDelete' => $onDelete,
        ];

        return $this;
    }

    /** Change an existing column to this definition, instead of adding it. */
    public function change(): self
    {
        $this->isChange = true;

        return $this;
    }
}
