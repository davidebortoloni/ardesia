<?php

// Strict types are off in this file on purpose: PHP itself converts the values
// of the database to the type of the property ("1.5" to float, 1 to true), and
// refuses the ones that do not fit.

namespace Ardesia\Models;

use Closure;
use ReflectionProperty;

/**
 * Reads and writes the properties of a model from inside its class, so that
 * properties with a private setter can be filled too.
 */
final readonly class Access
{
    /** @var Closure(object, array<string, mixed>, array<string, Field>): void */
    public Closure $fill;

    /** @var Closure(object, string, mixed): void */
    public Closure $set;

    /** @var Closure(object): array<string, mixed> without the ones computed by a hook */
    public Closure $all;

    /** @var Closure(object, string): mixed */
    public Closure $get;

    /** @var Closure(object, list<string>): void */
    public Closure $forget;

    /**
     * @param class-string $class
     * @param array<string, ReflectionProperty> $hooked properties whose set hook must not run
     */
    public function __construct(string $class, array $hooked)
    {
        $set = static function (object $model, string $property, mixed $value) use ($hooked): void {
            isset($hooked[$property]) ? $hooked[$property]->setRawValue($model, $value) : $model->{$property} = $value;
        };
        $this->set = self::inside($class, $set);

        // The common case does not pay for the other one: this runs for every row.
        $this->fill = self::inside($class, $hooked === []
            ? static function (object $model, array $row, array $fields): void {
                foreach ($row as $column => $value) {
                    $field = $fields[$column] ?? null;

                    if ($field instanceof Field) {
                        $model->{$field->property} = $value === null || $field->read === null ? $value : ($field->read)($value);
                    }
                }
            }
        : static function (object $model, array $row, array $fields) use ($set): void {
            foreach ($row as $column => $value) {
                $field = $fields[$column] ?? null;

                if ($field instanceof Field) {
                    $set($model, $field->property, $value === null || $field->read === null ? $value : ($field->read)($value));
                }
            }
        });
        $this->all = self::inside($class, static fn (object $model): array => get_mangled_object_vars($model));
        $this->get = self::inside($class, static fn (object $model, string $property): mixed => $model->{$property} ?? null);
        $this->forget = self::inside($class, static function (object $model, array $properties): void {
            foreach ($properties as $property) {
                unset($model->{$property});
            }
        });
    }

    /** @param class-string $class */
    private static function inside(string $class, Closure $closure): Closure
    {
        return Closure::bind($closure, null, $class);
    }
}
