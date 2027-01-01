<?php

declare(strict_types=1);

namespace Ardesia\Models;

use WeakReference;

/**
 * The models that came from the same query. When a relation of one of them is
 * read, it is loaded for all of them: one query instead of one for each.
 */
final class Siblings
{
    /** @var list<WeakReference<Model>> */
    private array $models = [];

    public function add(Model $model): void
    {
        $this->models[] = WeakReference::create($model);
    }

    /** @return list<Model> the ones somebody still uses */
    public function alive(): array
    {
        $alive = [];

        foreach ($this->models as $reference) {
            if (($model = $reference->get()) !== null) {
                $alive[] = $model;
            }
        }

        return $alive;
    }
}
