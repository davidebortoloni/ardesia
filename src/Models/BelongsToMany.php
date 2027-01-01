<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Ardesia\Database\Connection;
use Ardesia\Support\Collection;
use Ardesia\Support\Str;
use Attribute;
use Closure;

/**
 * A table in the middle holds the pairs: posts and tags through post_tag.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class BelongsToMany extends Relation
{
    /** The column of the join that says which model a row belongs to. */
    private const string OWNER = 'pivot_owner';

    /**
     * @param class-string<Model> $model
     * @param list<string> $with other columns of the table in the middle, read with $tag->extra('pivot_…')
     */
    public function __construct(
        string $model,
        private readonly ?string $table = null,
        private readonly ?string $foreignKey = null,
        private readonly ?string $relatedKey = null,
        private readonly array $with = [],
    ) {
        $this->related = $model;
    }

    public function load(array $models, ?Closure $constrain): void
    {
        $query = $this->joined()->whereIn("{$this->table()}.{$this->foreignKey()}", self::values($models, $this->owner->key->column));
        $constrain === null || $constrain($query);
        $groups = [];

        foreach ($query->get() as $related) {
            $groups[self::index($related->extra(self::OWNER))][] = $related;
        }

        foreach ($models as $model) {
            $model->link($this->name, new Collection($groups[self::index($model->key())] ?? []));
        }
    }

    public function query(Model $model): ModelQuery
    {
        return $this->joined()->where("{$this->table()}.{$this->foreignKey()}", $model->key() ?? throw new ModelException('Save the model before using its relations.'));
    }

    public function correlated(): ModelQuery
    {
        return $this->joined(false)->whereColumn("{$this->table()}.{$this->foreignKey()}", '=', "{$this->owner->table}.{$this->owner->key->column}");
    }

    public function links(Connection $connection, Model $model): Links
    {
        return new Links($connection, $this->table(), $this->foreignKey(), $this->relatedKey(), $model->key() ?? throw new ModelException('Save the model before linking others to it.'));
    }

    /** @return ModelQuery<Model> */
    private function joined(bool $select = true): ModelQuery
    {
        $related = $this->related();
        $query = $this->newQuery()->join($this->table(), "{$this->table()}.{$this->relatedKey()}", '=', "{$related->table}.{$related->key->column}");

        return $select
            ? $query->select("{$related->table}.*", "{$this->table()}.{$this->foreignKey()} as ".self::OWNER, ...array_map(fn (string $column): string => "{$this->table()}.{$column} as pivot_{$column}", $this->with))
            : $query;
    }

    private function table(): string
    {
        if ($this->table !== null) {
            return $this->table;
        }

        $names = array_map(static fn (string $class): string => Str::snake(substr((string) strrchr('\\'.$class, '\\'), 1)), [$this->owner->class, $this->related()->class]);
        sort($names);

        return implode('_', $names);
    }

    private function foreignKey(): string
    {
        return $this->foreignKey ?? $this->foreignKeyOf($this->owner);
    }

    private function relatedKey(): string
    {
        return $this->relatedKey ?? $this->foreignKeyOf($this->related());
    }
}
