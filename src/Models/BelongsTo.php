<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Ardesia\Support\Str;
use Attribute;
use Closure;

/**
 * This table holds the id of the other model: a post belongs to its author.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class BelongsTo extends Relation
{
    /** @param string|null $foreignKey the column of this table; author_id for a property called $author */
    public function __construct(private readonly ?string $foreignKey = null, private readonly ?string $ownerKey = null)
    {
    }

    public function foreignKey(): string
    {
        return $this->foreignKey ?? Str::snake($this->name).'_'.$this->ownerKey();
    }

    public function ownerKey(): string
    {
        return $this->ownerKey ?? $this->related()->key->column;
    }

    public function load(array $models, ?Closure $constrain): void
    {
        $foreignKey = $this->foreignKey();
        $ids = self::values($models, $foreignKey);
        $found = [];

        if ($ids !== []) {
            $query = $this->newQuery()->whereIn($this->ownerKey(), $ids);
            $constrain === null || $constrain($query);

            foreach ($query->get() as $related) {
                $found[self::index($related->column($this->ownerKey()))] = $related;
            }
        }

        foreach ($models as $model) {
            $related = $found[self::index($model->column($foreignKey))] ?? null;

            if ($related !== null || $this->isNullable) {
                $model->link($this->name, $related);
            }
        }
    }

    public function query(Model $model): ModelQuery
    {
        return $this->newQuery()->where($this->ownerKey(), $model->column($foreignKey = $this->foreignKey()) ?? throw new ModelException("The column [{$foreignKey}] is empty."));
    }

    public function correlated(): ModelQuery
    {
        return $this->newQuery()->whereColumn("{$this->related()->table}.{$this->ownerKey()}", '=', "{$this->owner->table}.{$this->foreignKey()}");
    }
}
