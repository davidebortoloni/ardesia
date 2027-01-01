<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Ardesia\Database\Connection;
use Ardesia\Database\Grammar\Grammar;
use Ardesia\Database\Query\Bindings;
use Ardesia\Database\Query\Builder;
use Ardesia\Database\Query\RecordNotFound;
use Ardesia\Support\Clock;
use Ardesia\Support\Collection;
use Ardesia\Support\Str;
use Closure;

/**
 * A query whose rows become models.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
final class ModelQuery extends Builder
{
    /** @var array<string, (Closure(ModelQuery<Model>): mixed)|null> the relations to load, with dots for the nested ones */
    private array $with = [];

    /** @var 'without'|'with'|'only' */
    private string $deleted = 'without';

    private bool $touches = true;

    /** @param Mapper $mapper the description of TModel */
    public function __construct(Connection $connection, public readonly Mapper $mapper)
    {
        parent::__construct($connection);
        $this->from($mapper->table);
    }

    /**
     * Load these relations together with the models: with('author', 'comments.author').
     * Relations also load by themselves when they are read; use this to choose
     * the moment, or to filter them: with(comments: fn ($query) => $query->limit(3)).
     *
     * @param string|(Closure(ModelQuery<Model>): mixed) ...$relations
     *
     * @return static
     */
    public function with(string|Closure ...$relations): static
    {
        foreach ($relations as $name => $relation) {
            [$path, $constrain] = is_string($relation) ? [$relation, null] : [(string) $name, $relation];
            $this->mapper->relation(explode('.', $path)[0]);
            $this->with[$path] = $constrain;
        }

        return $this;
    }

    /**
     * Count a relation into a column: withCount('comments') fills commentsCount.
     *
     * @return static
     */
    public function withCount(string ...$relations): static
    {
        if ($this->columns === []) {
            $this->select("{$this->mapper->table}.*");
        }

        foreach ($relations as $name) {
            $this->selectSub($this->mapper->relation($name)->correlated()->selectRaw('count(*)'), Str::snake($name).'_count');
        }

        return $this;
    }

    /**
     * Only the models with at least one related row, filtered when asked.
     *
     * @param (Closure(ModelQuery<Model>): mixed)|null $constrain
     *
     * @return static
     */
    public function whereHas(string $relation, ?Closure $constrain = null): static
    {
        return $this->whereExists($this->existence($relation, $constrain));
    }

    /**
     * @param (Closure(ModelQuery<Model>): mixed)|null $constrain
     *
     * @return static
     */
    public function whereDoesntHave(string $relation, ?Closure $constrain = null): static
    {
        return $this->whereNotExists($this->existence($relation, $constrain));
    }

    /** @return static */
    public function whereKey(int|string $key): static
    {
        return $this->where($this->keyColumn(), $key);
    }

    /** These values, with the names of the properties: whereMatches(author: $anna, isPublic: true). */
    public function whereMatches(mixed ...$values): static
    {
        foreach ($values as $property => $value) {
            $field = $this->mapper->fieldOf((string) $property);
            $relation = $field === null ? $this->mapper->relation((string) $property) : null;

            match (true) {
                $field !== null => $this->where($field->column, $field->toDatabase($value)),
                $relation instanceof BelongsTo && ($value === null || $value instanceof Model) => $this->where($relation->foreignKey(), $value?->column($relation->ownerKey())),
                default => throw new ModelException("The property [{$property}] of [{$this->mapper->class}] is not a column of its table."),
            };
        }

        return $this;
    }

    /** @return static */
    public function latest(string $column = 'created_at'): static
    {
        return $this->orderByDesc($column);
    }

    /** @return static */
    public function oldest(string $column = 'created_at'): static
    {
        return $this->orderBy($column);
    }

    /** @return static */
    public function withDeleted(): static
    {
        $this->deleted = 'with';

        return $this;
    }

    /** @return static */
    public function onlyDeleted(): static
    {
        $this->deleted = 'only';

        return $this;
    }

    /** @return static */
    public function withoutTimestamps(): static
    {
        $this->touches = false;

        return $this;
    }

    /** @return TModel|null */
    public function find(int|string $id, ?string $column = null): ?Model
    {
        return (clone $this)->where($column ?? $this->keyColumn(), $id)->first();
    }

    /** @return TModel */
    public function findOrFail(int|string $id): Model
    {
        return $this->find($id) ?? throw new RecordNotFound($this->itemName());
    }

    /**
     * @param iterable<int|string> $ids
     *
     * @return Collection<int, TModel>
     */
    public function findMany(iterable $ids): Collection
    {
        return (clone $this)->whereIn($this->keyColumn(), $ids)->get();
    }

    /**
     * The first match, or a new saved model with these values. Names are properties.
     *
     * @param array<string, mixed> $search
     * @param array<string, mixed> $values
     *
     * @return TModel
     */
    public function firstOrCreate(array $search, array $values = []): Model
    {
        /** @var TModel */
        return $this->matching($search) ?? new ($this->mapper->class)(...[...$search, ...$values])->save();
    }

    /**
     * @param array<string, mixed> $search
     * @param array<string, mixed> $values
     *
     * @return TModel
     */
    public function updateOrCreate(array $search, array $values): Model
    {
        /** @var TModel */
        return $this->matching($search)?->update(...$values) ?? new ($this->mapper->class)(...[...$search, ...$values])->save();
    }

    public function update(array $values): int
    {
        $column = $this->mapper->fields['updated_at'] ?? null;

        if ($this->touches && $column !== null) {
            $values += ['updated_at' => Clock::now()];
        }

        return parent::update($values);
    }

    /** Delete the rows, or fill their date when the model has soft deletes. */
    public function delete(): int
    {
        return $this->mapper->deletedAt === null ? parent::delete() : $this->update([$this->mapper->deletedAt => Clock::now()]);
    }

    public function forceDelete(): int
    {
        return parent::delete();
    }

    public function toSql(Grammar $grammar, Bindings $bindings): string
    {
        // With a join, * would also bring the columns of the other tables, and overwrite the id.
        return $this->columns === [] && $this->joins !== []
            ? (clone $this)->select("{$this->mapper->table}.*")->toSql($grammar, $bindings)
            : parent::toSql($grammar, $bindings);
    }

    public function hasConditions(): bool
    {
        return parent::hasConditions() || ($this->mapper->deletedAt !== null && $this->deleted !== 'with');
    }

    public function conditionsToSql(Grammar $grammar, Bindings $bindings): string
    {
        $sql = parent::conditionsToSql($grammar, $bindings);

        if ($this->mapper->deletedAt === null || $this->deleted === 'with') {
            return $sql;
        }

        $check = $grammar->column("{$this->mapper->table}.{$this->mapper->deletedAt}").($this->deleted === 'only' ? ' is not null' : ' is null');

        return $sql === '' ? $check : "({$sql}) and {$check}";
    }

    protected function items(array $rows): array
    {
        $siblings = count($rows) > 1 && $this->mapper->relations !== [] ? new Siblings() : null;
        $models = [];

        foreach ($rows as $row) {
            $model = $this->mapper->newModel();
            $model->hydrate($row, $siblings);
            $siblings?->add($model);
            $models[] = $model;
        }

        if ($models !== []) {
            $this->loadRelations($models);
        }

        /** @var list<TModel> */
        return $models;
    }

    protected function itemName(): string
    {
        return substr((string) strrchr('\\'.$this->mapper->class, '\\'), 1);
    }

    /** @param list<Model> $models */
    private function loadRelations(array $models): void
    {
        $relations = [];

        foreach ($this->with as $path => $constrain) {
            [$name, $nested] = self::split($path);
            $relations[$name] ??= ['constrain' => null, 'nested' => []];

            if ($nested === null) {
                $relations[$name]['constrain'] = $constrain;
            } else {
                $relations[$name]['nested'][$nested] = $constrain;
            }
        }

        foreach ($relations as $name => ['constrain' => $constrain, 'nested' => $nested]) {
            $this->mapper->relation($name)->load($models, static function (ModelQuery $query) use ($constrain, $nested): void {
                $query->with = [...$query->with, ...$nested];
                $constrain === null || $constrain($query);
            });
        }
    }

    /**
     * @param (Closure(ModelQuery<Model>): mixed)|null $constrain
     *
     * @return ModelQuery<Model>
     */
    private function existence(string $path, ?Closure $constrain): self
    {
        [$name, $nested] = self::split($path);
        $query = $this->mapper->relation($name)->correlated()->selectRaw('1');

        if ($nested !== null) {
            return $query->whereHas($nested, $constrain);
        }

        $constrain === null || $constrain($query);

        return $query;
    }

    /**
     * @param array<string, mixed> $search
     *
     * @return TModel|null
     */
    private function matching(array $search): ?Model
    {
        return (clone $this)->whereMatches(...$search)->first();
    }

    /** @return array{string, string|null} comments.author is the relation "comments", then "author" */
    private static function split(string $path): array
    {
        $parts = explode('.', $path, 2);

        return [$parts[0], $parts[1] ?? null];
    }

    private function keyColumn(): string
    {
        return "{$this->mapper->table}.{$this->mapper->key->column}";
    }
}
