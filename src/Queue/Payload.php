<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use Ardesia\Models\Model;
use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Turns a job into text and back.
 *
 * The text is JSON with the values of the constructor, never PHP's own
 * serialization: it can be read, it survives a new release of the code, and
 * whoever manages to write in the table cannot create any object they like.
 * A model is stored as its key, and read again from the database.
 */
final class Payload
{
    private const string DATE = 'Y-m-d\TH:i:s.uP';

    public static function encode(Job $job): string
    {
        return json_encode(['job' => $job::class, 'data' => self::values($job)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @throws MissingModel when a model of the job has been deleted in the meantime */
    public static function decode(string $payload): Job
    {
        $data = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        $class = is_array($data) ? $data['job'] ?? null : null;

        if (! is_array($data) || ! is_string($class) || ! is_a($class, Job::class, true)) {
            throw new LogicException('The payload ['.(is_string($class) ? $class : 'unknown').'] is not a job.');
        }

        return self::build($class, is_array($data['data'] ?? null) ? $data['data'] : []);
    }

    /** @return array<string, mixed> what the constructor of this object received */
    public static function values(object $object): array
    {
        $values = [];

        foreach (self::parameters($object::class) as $parameter) {
            $name = $parameter->getName();
            $property = new ReflectionClass($object)->hasProperty($name) ? new ReflectionClass($object)->getProperty($name) : null;
            $value = $property === null
                ? throw new LogicException('The constructor of ['.$object::class."] must keep \${$name} in a property with the same name, or it cannot be stored.")
                : $property->getValue($object);
            $values[$name] = self::pack($value, $object::class.'::$'.$name);
        }

        return $values;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @param array<array-key, mixed> $values
     *
     * @return T
     */
    public static function build(string $class, array $values): object
    {
        $arguments = [];

        foreach (self::parameters($class) as $parameter) {
            if (array_key_exists($parameter->getName(), $values)) {
                $arguments[$parameter->getName()] = self::unpack($values[$parameter->getName()], $parameter);
            }
        }

        return new $class(...$arguments);
    }

    private static function pack(mixed $value, string $where): mixed
    {
        return match (true) {
            $value === null, is_scalar($value) => $value,
            is_array($value) => array_map(static fn (mixed $item): mixed => is_object($item)
                ? throw new LogicException("The list in {$where} holds objects: only the values of a list are stored, so give it their ids.")
                : self::pack($item, $where), $value),
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(self::DATE),
            $value instanceof Model => $value->key() ?? throw new LogicException("The model in {$where} must be saved before it can be stored in a job."),
            is_object($value) && ! $value instanceof \Closure => ['class' => $value::class, 'data' => self::values($value)],
            default => throw new LogicException("{$where} holds a ".get_debug_type($value).', which cannot be stored in a job.'),
        };
    }

    private static function unpack(mixed $value, ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();
        $class = $type instanceof ReflectionNamedType && ! $type->isBuiltin() ? $type->getName() : null;

        if ($value === null || $class === null) {
            return $value;
        }

        if (is_a($class, BackedEnum::class, true) && (is_int($value) || is_string($value))) {
            return $class::from($value);
        }

        if (is_a($class, DateTimeInterface::class, true) && is_string($value)) {
            return new DateTimeImmutable($value);
        }

        if (is_a($class, Model::class, true) && (is_int($value) || is_string($value))) {
            return $class::find($value) ?? throw new MissingModel($class, $value);
        }

        $actual = is_array($value) ? $value['class'] ?? null : null;

        // The declared type limits what can be built.
        if (is_array($value) && is_string($actual) && class_exists($actual) && is_a($actual, $class, true)) {
            return self::build($actual, is_array($value['data'] ?? null) ? $value['data'] : []);
        }

        throw new LogicException("The stored value of \${$parameter->getName()} is not a {$class}.");
    }

    /**
     * @param class-string $class
     *
     * @return list<ReflectionParameter>
     */
    private static function parameters(string $class): array
    {
        return new ReflectionClass($class)->getConstructor()?->getParameters() ?? [];
    }
}
