<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Ardesia\Container\Container;
use Ardesia\Database\Connection;
use Ardesia\Database\Database;
use Ardesia\Database\Query\RecordNotFound;
use Ardesia\Routing\RouteBound;
use Ardesia\Support\Clock;
use Ardesia\Support\Collection;
use Ardesia\Support\Uuid;
use Closure;
use DateTimeInterface;
use JsonSerializable;

/**
 * A row of a table as an object. Every public property is a column, unless its
 * attribute makes it a relation.
 *
 * @phpstan-consistent-constructor
 */
abstract class Model implements JsonSerializable, RouteBound
{
    /** @var Database|(Closure(): Database)|null */
    private static Database|Closure|null $database = null;

    /** @var array<string, mixed> the row as the database has it */
    private array $row = [];

    private bool $isStored = false;

    /** @var array<string, mixed> the relations loaded by the framework */
    private array $linked = [];

    private ?Siblings $siblings = null;

    /** @param mixed ...$values by property name, as in new Post(title: 'Slate', author: $anna) */
    final public function __construct(mixed ...$values)
    {
        $mapper = self::mapper();
        $mapper->forget($this, array_keys($mapper->relations));
        $this->fill(...$values);
    }

    /**
     * The database every model uses. Set once, when the application starts.
     *
     * @param Database|Closure(): Database $database
     */
    public static function useDatabase(Database|Closure $database): void
    {
        self::$database = $database;
    }

    /** @return ModelQuery<static> */
    public static function query(): ModelQuery
    {
        /** @var ModelQuery<static> */
        return new ModelQuery(self::connection(), self::mapper());
    }

    public static function find(int|string $id): ?static
    {
        return static::query()->find($id);
    }

    public static function findOrFail(int|string $id): static
    {
        return static::query()->find($id) ?? throw new RecordNotFound(static::class);
    }

    /** @return Collection<int, static> */
    public static function all(): Collection
    {
        return static::query()->get();
    }

    public static function create(mixed ...$values): static
    {
        return new static(...$values)->save();
    }

    public static function fromRoute(string $value, ?string $field, Container $container): ?static
    {
        $key = self::mapper()->key->column;
        $field ??= $key;

        // "12abc" is not an id: some databases would fail, others would find 12.
        if ($field === $key && self::mapper()->hasAutomaticKey && filter_var($value, FILTER_VALIDATE_INT) === false) {
            return null;
        }

        return static::query()->where($field, $value)->first();
    }

    public function toRoute(?string $field): string
    {
        $value = $this->column($field ?? self::mapper()->key->column);

        return is_scalar($value) ? (string) $value : throw new ModelException(static::class.' cannot be in an address before it is saved.');
    }

    public static function mapper(): Mapper
    {
        return Mapper::of(static::class);
    }

    public static function connection(): Connection
    {
        if (self::$database instanceof Closure) {
            self::$database = (self::$database)();
        }

        $database = self::$database ?? throw new ModelException('The models have no database yet: start the application, or call Model::useDatabase().');

        return $database->connection(self::mapper()->connection);
    }

    /** @return $this */
    public function fill(mixed ...$values): static
    {
        foreach ($values as $name => $value) {
            if (! is_string($name) || ! self::mapper()->has($name)) {
                throw new ModelException('The model ['.static::class."] has no property [{$name}].");
            }

            // Runs outside the class of the model: a property with a private setter stays protected.
            $this->{$name} = $value;
        }

        return $this;
    }

    /** Insert the model, or update the columns that changed. */
    public function save(): static
    {
        $this->isStored ? $this->performUpdate() : $this->performInsert();

        return $this;
    }

    public function update(mixed ...$values): static
    {
        return $this->fill(...$values)->save();
    }

    public function delete(): void
    {
        $mapper = self::mapper();
        $this->deleting();

        if ($mapper->deletedAt === null) {
            $this->forceDelete();
        } else {
            $now = Clock::now();
            $this->thisRow()->update([$mapper->deletedAt => $now]);
            $this->remember([$mapper->deletedAt => $now]);
        }

        $this->deleted();
    }

    /** Remove the row for good, also from a model with soft deletes. */
    public function forceDelete(): void
    {
        $this->thisRow()->forceDelete();
        $this->isStored = false;
    }

    /** Bring back a model deleted with soft deletes. */
    public function restore(): static
    {
        $column = self::mapper()->deletedAt ?? throw new ModelException('The model ['.static::class.'] has no soft deletes.');
        $this->thisRow()->update([$column => null]);
        $this->remember([$column => null]);

        return $this;
    }

    public function isDeleted(): bool
    {
        $column = self::mapper()->deletedAt;

        return ! $this->isStored || ($column !== null && ($this->row[$column] ?? null) !== null);
    }

    /** Read the row again, and forget the relations. */
    public function refresh(): static
    {
        $row = $this->thisRow()->rows()[0] ?? throw new RecordNotFound(static::class);
        $mapper = self::mapper();
        $mapper->forget($this, array_keys($mapper->relations));
        $this->linked = [];
        $this->row = $row;
        $mapper->fill($this, $row);

        return $this;
    }

    public function isStored(): bool
    {
        return $this->isStored;
    }

    /** @return array<string, mixed> the columns that changed since the last save */
    public function changes(): array
    {
        $mapper = self::mapper();
        $this->alignRelations();
        $before = $mapper->newModel();
        $mapper->fill($before, $this->row);
        $before = $mapper->all($before);
        $now = $mapper->all($this);
        $changes = [];

        foreach ($mapper->fields as $column => $field) {
            $name = $field->property;

            if ($field->isComputed || ! array_key_exists($name, $now)) {
                continue;
            }

            // Without a stored value there is nothing to compare: a default is a change too.
            $same = array_key_exists($column, $this->row) && array_key_exists($name, $before) && ($now[$name] === $before[$name]
                || ($now[$name] instanceof DateTimeInterface && $before[$name] instanceof DateTimeInterface && $now[$name] == $before[$name]));

            if (! $same) {
                $changes[$column] = $field->toDatabase($now[$name]);
            }
        }

        // A foreign key without its own property is known only through the relation.
        foreach ($this->foreignKeysWithoutProperty() as $column => $value) {
            if (($this->row[$column] ?? null) !== $value) {
                $changes[$column] = $value;
            }
        }

        return $changes;
    }

    public function isChanged(?string $property = null): bool
    {
        $changes = $this->changes();

        return $property === null ? $changes !== [] : array_key_exists(self::mapper()->fieldOf($property)->column ?? $property, $changes);
    }

    public function key(): int|string|null
    {
        $key = self::mapper()->get($this, self::mapper()->key->property);

        return is_int($key) || is_string($key) ? $key : null;
    }

    /** Whether both are the same row. */
    public function is(?self $other): bool
    {
        return $other !== null && $other::class === static::class && $this->key() !== null && $this->key() === $other->key();
    }

    /** A value the query returned that is not a property, such as a count. */
    public function extra(string $column): mixed
    {
        return $this->row[$column] ?? null;
    }

    /**
     * The rows of a relation, to filter them further: $user->related('posts')->where(...).
     *
     * @return ModelQuery<Model>
     */
    public function related(string $relation): ModelQuery
    {
        return self::mapper()->relation($relation)->query($this);
    }

    /** Link and unlink models through the table in the middle of a BelongsToMany. */
    public function links(string $relation): Links
    {
        $links = self::mapper()->relation($relation);

        if (! $links instanceof BelongsToMany) {
            throw new ModelException("The relation [{$relation}] has no table in the middle.");
        }

        // The loaded list is about to become old.
        self::mapper()->forget($this, [$relation]);
        unset($this->linked[$relation]);

        return $links->links(self::connection(), $this);
    }

    public function hasLoaded(string $relation): bool
    {
        return array_key_exists($relation, self::mapper()->all($this));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return self::mapper()->toArray($this);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return self::mapper()->toArray($this);
    }

    /**
     * A relation that is not loaded yet. It is loaded for every model that came
     * from the same query, so a loop never makes one query for each model.
     */
    public function __get(string $name): mixed
    {
        $mapper = self::mapper();
        $relation = $mapper->relations[$name] ?? throw new ModelException('The model ['.static::class."] has no property [{$name}].");
        $models = array_values(array_filter($this->siblings?->alive() ?? [], static fn (Model $model): bool => ! $model->hasLoaded($name)));
        $relation->load(in_array($this, $models, true) ? $models : [$this], null);

        if (! $this->hasLoaded($name)) {
            throw new ModelException("The relation [{$name}] of [".static::class."] [{$this->key()}] leads to a row that does not exist. If that can happen, make the property nullable.");
        }

        return $mapper->get($this, $name);
    }

    public function __isset(string $name): bool
    {
        return isset(self::mapper()->relations[$name]) && $this->__get($name) !== null;
    }

    /** Queued jobs carry only the key: the row is read again when they run. */
    public function __serialize(): array
    {
        return ['key' => $this->isStored ? $this->key() : throw new ModelException('Save the model ['.static::class.'] before sending it to a queue.')];
    }

    /** @param array{key: int|string} $data */
    public function __unserialize(array $data): void
    {
        $mapper = self::mapper();
        $row = new ModelQuery(self::connection(), $mapper)->withDeleted()->where($mapper->key->column, $data['key'])->rows()[0] ?? throw new RecordNotFound(static::class);
        $mapper->forget($this, array_keys($mapper->relations));
        $this->hydrate($row, null);
    }

    /**
     * @internal
     *
     * @param array<string, mixed> $row
     */
    final public function hydrate(array $row, ?Siblings $siblings): void
    {
        self::mapper()->fill($this, $row);
        $this->row = $row;
        $this->isStored = true;
        $this->siblings = $siblings;
    }

    /** @internal */
    final public function link(string $relation, mixed $value): void
    {
        self::mapper()->set($this, $relation, $value);
        $this->linked[$relation] = $value;
    }

    /** @internal the value of a column, also when it has no property */
    final public function column(string $column): mixed
    {
        $field = self::mapper()->fields[$column] ?? null;
        $value = $field === null ? null : self::mapper()->get($this, $field->property);

        return $value === null ? $this->row[$column] ?? null : ($value instanceof \BackedEnum ? $value->value : $value);
    }

    protected function creating(): void
    {
    }

    protected function created(): void
    {
    }

    protected function updating(): void
    {
    }

    protected function updated(): void
    {
    }

    protected function deleting(): void
    {
    }

    protected function deleted(): void
    {
    }

    private function performInsert(): void
    {
        $mapper = self::mapper();
        $this->creating();
        $this->touch('created_at', false);
        $this->touch('updated_at', false);

        if (! $mapper->hasAutomaticKey && $this->key() === null) {
            $mapper->set($this, $mapper->key->property, Uuid::v7());
        }

        $values = $this->changes();
        $query = self::connection()->table($mapper->table);

        if ($this->key() === null) {
            $id = $query->insertGetId($values, $mapper->key->column);
            $mapper->set($this, $mapper->key->property, $id);
            $values[$mapper->key->column] = $id;
        } else {
            $query->insert($values);
        }

        $this->isStored = true;
        $this->remember($values);

        // Columns with a default of the database: read them, so that every property has its value.
        $missing = array_any($mapper->fields, fn (Field $field): bool => ! $field->isComputed && ! array_key_exists($field->property, $mapper->all($this)));

        if ($missing) {
            $row = $this->thisRow()->rows()[0] ?? [];
            $this->row = $row;
            $mapper->fill($this, $row);
        }

        $this->created();
    }

    private function performUpdate(): void
    {
        $this->updating();

        if ($this->changes() === []) {
            return;
        }

        $this->touch('updated_at', true);
        $changes = $this->changes();
        $this->thisRow()->update($changes);
        $this->remember($changes);
        $this->updated();
    }

    private function touch(string $column, bool $always): void
    {
        $field = self::mapper()->fields[$column] ?? null;

        if ($field !== null && ($always ? ! array_key_exists($column, $this->changes()) : self::mapper()->get($this, $field->property) === null)) {
            self::mapper()->set($this, $field->property, Clock::now());
        }
    }

    /**
     * Keep the row equal to what was just written.
     *
     * @param array<string, mixed> $values
     */
    private function remember(array $values): void
    {
        $mapper = self::mapper();

        foreach ($values as $column => $value) {
            $this->row[$column] = $value;
            $field = $mapper->fields[$column] ?? null;

            // A cast can change the value while storing it, as hashing a password does.
            if ($field?->cast !== null || ($field !== null && $column === $mapper->deletedAt)) {
                $mapper->fill($this, [$column => $value]);
            }
        }
    }

    /** When the author changes, author_id follows; when author_id changes, the old author is forgotten. */
    private function alignRelations(): void
    {
        $mapper = self::mapper();

        foreach ($mapper->relations as $name => $relation) {
            if (! $relation instanceof BelongsTo || ! $this->hasLoaded($name)) {
                continue;
            }

            $related = $mapper->get($this, $name);
            $field = $mapper->fields[$relation->foreignKey()] ?? null;
            $key = $related instanceof self ? $related->column($relation->ownerKey()) ?? throw new ModelException("Save the [{$name}] before the [".static::class.'].') : null;

            if (! array_key_exists($name, $this->linked) || $this->linked[$name] !== $related) {
                $field === null || $mapper->set($this, $field->property, $key);
                $this->linked[$name] = $related;
            } elseif ($field !== null && $mapper->get($this, $field->property) !== $key) {
                $mapper->forget($this, [$name]);
                unset($this->linked[$name]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function foreignKeysWithoutProperty(): array
    {
        $mapper = self::mapper();
        $keys = [];

        foreach ($mapper->relations as $name => $relation) {
            if ($relation instanceof BelongsTo && ! isset($mapper->fields[$relation->foreignKey()]) && $this->hasLoaded($name)) {
                $related = $mapper->get($this, $name);
                $keys[$relation->foreignKey()] = $related instanceof self ? $related->column($relation->ownerKey()) : null;
            }
        }

        return $keys;
    }

    /** @return ModelQuery<static> */
    private function thisRow(): ModelQuery
    {
        if (! $this->isStored) {
            throw new ModelException('The model ['.static::class.'] is not in the database.');
        }

        $column = self::mapper()->key->column;

        // The key in the row, not the one in the property: that one may have just changed.
        return static::query()->withDeleted()->withoutTimestamps()->where($column, $this->row[$column] ?? $this->key());
    }
}
