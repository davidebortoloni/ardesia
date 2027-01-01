<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Ardesia\Support\Str;
use Closure;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * How two models are connected. Written as an attribute on a typed property.
 */
abstract class Relation
{
    /** The property with the relation. */
    public private(set) string $name;

    public private(set) bool $isNullable;

    protected private(set) Mapper $owner;

    /** @var class-string<Model>|null */
    protected ?string $related = null;

    private ?Mapper $relatedMapper = null;

    /**
     * Load the relation of many models with one query.
     *
     * @param list<Model> $models
     * @param (Closure(ModelQuery<Model>): mixed)|null $constrain
     */
    abstract public function load(array $models, ?Closure $constrain): void;

    /**
     * The related rows of one model, to go on querying.
     *
     * @return ModelQuery<Model>
     */
    abstract public function query(Model $model): ModelQuery;

    /**
     * The related rows of each row of an outer query, for counts and "where it has".
     *
     * @return ModelQuery<Model>
     */
    abstract public function correlated(): ModelQuery;

    /** @internal called once, when the class is first used */
    public function describe(Mapper $owner, ReflectionProperty $property): static
    {
        $type = $property->getType();
        $this->owner = $owner;
        $this->name = $property->getName();
        $this->isNullable = $type === null || $type->allowsNull();

        if ($this->related === null && $type instanceof ReflectionNamedType && is_a($type->getName(), Model::class, true)) {
            $this->related = $type->getName();
        }

        if ($this->related === null) {
            throw new ModelException("The relation [{$owner->class}::\${$this->name}] must say which model it leads to.");
        }

        return $this;
    }

    public function related(): Mapper
    {
        /** @var class-string<Model> $related */
        $related = $this->related;

        return $this->relatedMapper ??= Mapper::of($related);
    }

    /** @return ModelQuery<Model> */
    protected function newQuery(): ModelQuery
    {
        return ($this->related()->class)::query();
    }

    protected function foreignKeyOf(Mapper $mapper): string
    {
        return Str::snake(substr((string) strrchr('\\'.$mapper->class, '\\'), 1)).'_'.$mapper->key->column;
    }

    /**
     * The different values of a column, without the empty ones.
     *
     * @param list<Model> $models
     *
     * @return list<int|string>
     */
    protected static function values(array $models, string $column): array
    {
        $values = [];

        foreach ($models as $model) {
            $value = $model->column($column);

            if (is_int($value) || is_string($value)) {
                $values[$value] = $value;
            }
        }

        return array_values($values);
    }

    protected static function index(mixed $value): int|string
    {
        return is_int($value) || is_string($value) ? $value : '';
    }
}
