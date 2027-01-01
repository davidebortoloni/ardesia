<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Attribute;
use Closure;

/**
 * The other table holds the id of this model, once: a user has one profile.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class HasOne extends Relation
{
    public function __construct(private readonly ?string $foreignKey = null, private readonly ?string $localKey = null)
    {
    }

    public function load(array $models, ?Closure $constrain): void
    {
        $foreignKey = $this->foreignKey();
        $query = $this->newQuery()->whereIn($foreignKey, self::values($models, $this->localKey()));
        $constrain === null || $constrain($query);
        $found = [];

        foreach ($query->get() as $related) {
            $found[self::index($related->column($foreignKey))] ??= $related;
        }

        foreach ($models as $model) {
            $related = $found[self::index($model->column($this->localKey()))] ?? null;

            if ($related !== null || $this->isNullable) {
                $model->link($this->name, $related);
            }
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
