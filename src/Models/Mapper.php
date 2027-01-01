<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Ardesia\Support\Clock;
use Ardesia\Support\Str;
use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionEnum;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * What the framework knows about a model class. Reflection runs once for each
 * class and process.
 */
final class Mapper
{
    private const string JSON_DATE = 'Y-m-d\TH:i:s.u\Z';

    /** @var array<class-string<Model>, self> */
    private static array $mappers = [];

    public readonly string $table;

    public readonly ?string $connection;

    public readonly ?string $deletedAt;

    /** @var array<string, Field> by column */
    public readonly array $fields;

    /** @var array<string, Relation> by property */
    public readonly array $relations;

    public readonly Field $key;

    /** Whether the database chooses the key. */
    public readonly bool $hasAutomaticKey;

    private readonly Access $access;

    /** @var array<string, array{name: string, date: string|null, virtual: bool}> how each property appears in JSON */
    private readonly array $visible;

    private readonly Model $prototype;

    /** @param class-string<Model> $class */
    private function __construct(public readonly string $class)
    {
        $reflection = new ReflectionClass($class);

        if ($reflection->isAbstract()) {
            throw new ModelException("The model [{$class}] is abstract.");
        }

        $table = self::attribute($reflection, Table::class);
        $this->table = $table->name ?? Str::plural(Str::snake($reflection->getShortName()));
        $this->connection = $table?->connection;
        $this->deletedAt = self::attribute($reflection, SoftDeletes::class)?->column;
        $fields = $relations = $hooked = $visible = [];
        $key = null;

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $name = $property->getName();
            $relation = self::attribute($property, Relation::class);

            if (self::attribute($property, Hidden::class) === null) {
                $format = self::attribute($property, DateFormat::class)?->format;
                $visible[$name] = ['name' => Str::snake($name), 'date' => $format, 'virtual' => $property->isVirtual()];
            }

            if ($relation !== null) {
                $relations[$name] = $relation->describe($this, $property);
            } elseif (! $property->isVirtual()) {
                $field = self::field($property);
                $fields[$field->column] = $field;
                $key = self::attribute($property, Key::class) !== null || ($key === null && $name === 'id') ? $property : $key;
            }

            if ($property->hasHooks() && ! $property->isVirtual()) {
                $hooked[$name] = $property;
            }
        }

        if ($key === null) {
            throw new ModelException("The model [{$class}] needs a property called id, or one with the Key attribute.");
        }

        $this->fields = $fields;
        $this->relations = $relations;
        $this->visible = $visible;
        $this->key = $fields[self::column($key)];
        $this->hasAutomaticKey = (string) $key->getType() === 'int';
        $this->access = new Access($class, $hooked);
        $this->prototype = $reflection->newInstanceWithoutConstructor();
        $this->forget($this->prototype, array_keys($relations));
    }

    /** @param class-string<Model> $class */
    public static function of(string $class): self
    {
        return self::$mappers[$class] ??= new self($class);
    }

    public function newModel(): Model
    {
        return clone $this->prototype;
    }

    public function has(string $property): bool
    {
        return isset($this->relations[$property]) || $this->fieldOf($property) !== null;
    }

    public function fieldOf(string $property): ?Field
    {
        return array_find($this->fields, static fn (Field $field): bool => $field->property === $property);
    }

    public function relation(string $name): Relation
    {
        return $this->relations[$name] ?? throw new ModelException("The model [{$this->class}] has no relation [{$name}].");
    }

    /** @param array<string, mixed> $row */
    public function fill(Model $model, array $row): void
    {
        ($this->access->fill)($model, $row, $this->fields);
    }

    public function set(Model $model, string $property, mixed $value): void
    {
        ($this->access->set)($model, $property, $value);
    }

    /** Null also when the property has no value yet. */
    public function get(Model $model, string $property): mixed
    {
        return ($this->access->get)($model, $property);
    }

    /** @return array<string, mixed> the properties that have a value */
    public function all(Model $model): array
    {
        return ($this->access->all)($model);
    }

    /** @param list<string> $properties */
    public function forget(Model $model, array $properties): void
    {
        ($this->access->forget)($model, $properties);
    }

    /** @return array<string, mixed> */
    public function toArray(Model $model): array
    {
        $values = $this->all($model);
        $result = [];

        foreach ($this->visible as $property => ['name' => $name, 'date' => $format, 'virtual' => $virtual]) {
            if ($virtual || array_key_exists($property, $values)) {
                $value = $virtual ? $this->get($model, $property) : $values[$property];
                $result[$name] = $value instanceof DateTimeInterface ? self::date($value, $format) : $value;
            }
        }

        return $result;
    }

    private static function date(DateTimeInterface $value, ?string $format): string
    {
        return $format !== null ? $value->format($format) : Clock::toUtc($value)->format(self::JSON_DATE);
    }

    private static function field(ReflectionProperty $property): Field
    {
        $type = $property->getType();
        $name = $type instanceof ReflectionNamedType ? $type->getName() : 'mixed';
        $cast = self::attribute($property, Cast::class);

        return new Field(
            $property->getName(),
            self::column($property),
            self::attribute($property, Computed::class) !== null,
            $name === 'array',
            $cast,
            $cast !== null ? $cast->fromDatabase(...) : self::reader($name),
        );
    }

    /** @return (Closure(mixed): mixed)|null null when PHP converts the value by itself */
    private static function reader(string $type): ?Closure
    {
        $utc = Clock::utc();

        if (is_a($type, DateTimeImmutable::class, true) || $type === DateTimeInterface::class) {
            return static fn (mixed $value): mixed => is_string($value) ? new DateTimeImmutable($value, $utc) : $value;
        }

        if ($type === 'array') {
            return static fn (mixed $value): mixed => is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : $value;
        }

        if (is_a($type, BackedEnum::class, true)) {
            $number = (string) new ReflectionEnum($type)->getBackingType() === 'int';

            return static fn (mixed $value): BackedEnum => $type::from($number ? (is_numeric($value) ? (int) $value : 0) : (is_scalar($value) ? (string) $value : ''));
        }

        return null;
    }

    private static function column(ReflectionProperty $property): string
    {
        return self::attribute($property, Column::class)->name ?? Str::snake($property->getName());
    }

    /**
     * @template T of object
     *
     * @param ReflectionClass<Model>|ReflectionProperty $target
     * @param class-string<T> $attribute
     *
     * @return T|null
     */
    private static function attribute(ReflectionClass|ReflectionProperty $target, string $attribute): ?object
    {
        return array_first($target->getAttributes($attribute, ReflectionAttribute::IS_INSTANCEOF))?->newInstance();
    }
}
