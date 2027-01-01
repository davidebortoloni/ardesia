<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Container\Container;
use Ardesia\Container\Singleton;
use Ardesia\Http\UploadedFile;
use Ardesia\Support\Clock;
use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use LogicException;
use ReflectionClass;
use ReflectionEnum;
use ReflectionParameter;

/**
 * Turns raw input into Data objects, or into the list of what is wrong.
 */
#[Singleton]
final class Validator
{
    /** @var array<class-string<Data>, list<Shape>> */
    private array $shapes = [];

    public function __construct(private readonly Messages $messages)
    {
    }

    /**
     * @template T of Data
     *
     * @param class-string<T> $class
     * @param array<array-key, mixed> $input
     *
     * @return T
     */
    public function validate(string $class, array $input, Container $container): Data
    {
        $errors = [];
        $data = $this->build($class, $input, '', $container, $errors);

        if ($errors !== [] || $data === null) {
            throw new ValidationException($errors === [] ? ['' => ['The input is not valid.']] : $errors);
        }

        /** @var T */
        return $data;
    }

    /**
     * @param class-string<Data> $class
     * @param array<array-key, mixed> $input
     * @param array<string, non-empty-list<string>> $errors
     */
    private function build(string $class, array $input, string $prefix, Container $container, array &$errors): ?Data
    {
        $arguments = [];
        $before = count($errors);

        foreach ($this->shapes($class) as $shape) {
            $path = $prefix.$shape->field;
            $value = $input[$shape->field] ?? $input[$shape->name] ?? null;

            // HTML forms send an empty text for a field left empty.
            if ($value === '' || (is_string($value) && trim($value) === '')) {
                $value = null;
            }

            if ($value === null) {
                if ($shape->hasDefault && ! array_key_exists($shape->field, $input) && ! array_key_exists($shape->name, $input)) {
                    $arguments[$shape->name] = $shape->default;
                } elseif ($shape->isNullable) {
                    $arguments[$shape->name] = null;
                } elseif ($shape->hasDefault) {
                    $arguments[$shape->name] = $shape->default;
                } elseif ($shape->type === 'bool') {
                    // A checkbox that is not ticked is not sent at all.
                    $arguments[$shape->name] = false;
                } else {
                    $this->fail($errors, $path, new Failure('required'));
                }

                continue;
            }

            $value = $this->convert($shape->type, $value, $path, $shape->itemType, $container, $errors);

            if ($value instanceof Failure) {
                $this->fail($errors, $path, $value);

                continue;
            }

            foreach ($shape->rules as $rule) {
                $failure = $rule->check($value, new Context($path, $input, $container));

                if ($failure !== null) {
                    $this->fail($errors, $path, $failure);
                }
            }

            $arguments[$shape->name] = $value;
        }

        return count($errors) === $before ? new $class(...$arguments) : null;
    }

    /** @param array<string, non-empty-list<string>> $errors */
    private function convert(string $type, mixed $value, string $path, ?string $itemType, Container $container, array &$errors): mixed
    {
        return match (true) {
            $type === 'mixed' => $value,
            $type === 'string' => is_scalar($value) && ! is_bool($value) ? trim((string) $value) : new Failure('string'),
            $type === 'int' => $this->scalar($value, FILTER_VALIDATE_INT, 'int'),
            $type === 'float' => $this->scalar($value, FILTER_VALIDATE_FLOAT, 'float'),
            $type === 'bool' => $value === 'on' ? true : $this->scalar($value, FILTER_VALIDATE_BOOL, 'bool'),
            $type === 'array' => is_array($value) ? $this->items($value, $path, $itemType, $container, $errors) : new Failure('array'),
            $type === UploadedFile::class => $this->file($value),
            is_a($type, DateTimeInterface::class, true) => $this->date($value),
            is_a($type, BackedEnum::class, true) => $this->enum($type, $value),
            is_a($type, Data::class, true) => is_array($value) ? $this->build($type, $value, "{$path}.", $container, $errors) : new Failure('array'),
            default => throw new LogicException("The type [{$type}] cannot come from a request."),
        };
    }

    private function scalar(mixed $value, int $filter, string $message): int|float|bool|Failure
    {
        $converted = is_scalar($value) ? filter_var($value, $filter, FILTER_NULL_ON_FAILURE) : null;

        return is_int($converted) || is_float($converted) || is_bool($converted) ? $converted : new Failure($message);
    }

    /**
     * @param array<array-key, mixed> $items
     * @param array<string, non-empty-list<string>> $errors
     *
     * @return array<array-key, mixed>
     */
    private function items(array $items, string $path, ?string $type, Container $container, array &$errors): array
    {
        if ($type === null) {
            return $items;
        }

        $result = [];

        foreach (array_values($items) as $index => $item) {
            $value = $item === null ? new Failure('required') : $this->convert($type, $item, "{$path}.{$index}", null, $container, $errors);

            if ($value instanceof Failure) {
                $this->fail($errors, "{$path}.{$index}", $value);
            } else {
                $result[] = $value;
            }
        }

        return $result;
    }

    private function file(mixed $value): UploadedFile|Failure
    {
        return match (true) {
            ! $value instanceof UploadedFile => new Failure('file'),
            ! $value->isValid() => new Failure('upload'),
            default => $value,
        };
    }

    private function date(mixed $value): DateTimeImmutable|Failure
    {
        // Words such as "tomorrow" are valid for PHP but are not dates from a form.
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/D', $value) !== 1) {
            return new Failure('date');
        }

        try {
            $date = new DateTimeImmutable($value, Clock::utc());
        } catch (Exception) {
            return new Failure('date');
        }

        // PHP would read 31 February as 3 March.
        return $date->format('Y-m-d') === substr($value, 0, 10) ? $date : new Failure('date');
    }

    /** @param class-string<BackedEnum> $enum */
    private function enum(string $enum, mixed $value): BackedEnum|Failure
    {
        $number = (string) new ReflectionEnum($enum)->getBackingType() === 'int';
        $key = $number ? filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE) : $value;
        $case = is_int($key) || is_string($key) ? $enum::tryFrom($key) : null;

        return $case ?? new Failure('enum', ['allowed' => implode(', ', array_map(strval(...), array_column($enum::cases(), 'value')))]);
    }

    /** @param array<string, non-empty-list<string>> $errors */
    private function fail(array &$errors, string $path, Failure $failure): void
    {
        $errors[$path][] = $this->messages->text($path, $failure);
    }

    /**
     * @param class-string<Data> $class
     *
     * @return list<Shape>
     */
    private function shapes(string $class): array
    {
        return $this->shapes[$class] ??= array_map(
            static fn (ReflectionParameter $parameter): Shape => Shape::of($parameter),
            new ReflectionClass($class)->getConstructor()?->getParameters() ?? [],
        );
    }
}
