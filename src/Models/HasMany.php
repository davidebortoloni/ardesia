<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Ardesia\Support\Collection;
use Attribute;
use Closure;

/**
 * The other table holds the id of this model: a post has many comments.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class HasMany extends Relation
{
    /** @param class-string<Model> $model */
    public function __construct(string $model, private readonly ?string $foreignKey = null, private readonly ?string $localKey = null)
    {
        $this->related = $model;
    }

    public function load(array $models, ?Closure $constrain): void
    {
        $foreignKey = $this->foreignKey();
        $query = $this->newQuery()->whereIn($foreignKey, self::values($models, $this->localKey()));
        $constrain === null || $constrain($query);
        $groups = [];

        foreach ($query->get() as $related) {
            $groups[self::index($related->column($foreignKey))][] = $related;
        }

        foreach ($models as $model) {
            $model->link($this->name, new Collection($groups[self::index($model->column($this->localKey()))] ?? []));
        }
    }

    public function query(Model $model): ModelQuery
    {
        return $this->newQuery()->where($this->foreignKey(), $model->column($this->localKey()) ?? throw new ModelException('Save the model before using its relations.'));
    }

    public function correlated(): ModelQuery
    {
        return $this->newQuery()->whereColumn("{$this->related()->table}.{$this->foreignKey()}", '=', "{$this->owner->table}.{$this->localKey()}");
    }

    private function foreignKey(): string
    {
        return $this->foreignKey ?? $this->foreignKeyOf($this->owner);
    }

    private function localKey(): string
    {
        return $this->localKey ?? $this->owner->key->column;
    }
}
