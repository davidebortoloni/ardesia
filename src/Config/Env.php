<?php

declare(strict_types=1);

namespace Ardesia\Config;

use BackedEnum;

/**
 * Environment variables with typed getters. Values are only read while the
 * configuration is built, never by application code.
 */
final readonly class Env
{
    /** @param array<string, string> $values */
    public function __construct(private array $values)
    {
    }

    /** Real environment variables win over the ones in the file. */
    public static function load(string $path): self
    {
        $file = is_file($path) ? EnvFile::parse((string) file_get_contents($path)) : [];

        return new self([...$file, ...getenv()]);
    }

    public function has(string $key): bool
    {
        return ($this->values[$key] ?? '') !== '';
    }

    /** @return ($default is null ? string|null : string) */
    public function string(string $key, ?string $default = null): ?string
    {
        return $this->has($key) ? $this->values[$key] : $default;
    }

    public function required(string $key): string
    {
        return $this->string($key) ?? throw ConfigException::missing($key);
    }

    public function int(string $key, int $default): int
    {
        return $this->filtered($key, $default, FILTER_VALIDATE_INT, 'a whole number');
    }

    public function float(string $key, float $default): float
    {
        return $this->filtered($key, $default, FILTER_VALIDATE_FLOAT, 'a number');
    }

    public function bool(string $key, bool $default): bool
    {
        return $this->filtered($key, $default, FILTER_VALIDATE_BOOL, 'true or false');
    }

    /**
     * @template T of BackedEnum
     *
     * @param T $default decides the enum
     *
     * @return T
     */
    public function enum(string $key, BackedEnum $default): BackedEnum
    {
        if (! $this->has($key)) {
            return $default;
        }

        return $default::tryFrom($this->values[$key])
            ?? throw ConfigException::invalid($key, 'one of: '.implode(', ', array_column($default::cases(), 'value')));
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $this->string($key, ''))), static fn (string $item): bool => $item !== ''));
    }

    /**
     * @template T of int|float|bool
     *
     * @param T $default
     *
     * @return T
     */
    private function filtered(string $key, int|float|bool $default, int $filter, string $expected): int|float|bool
    {
        if (! $this->has($key)) {
            return $default;
        }

        /** @var T|null $value */
        $value = filter_var($this->values[$key], $filter, FILTER_NULL_ON_FAILURE);

        return $value ?? throw ConfigException::invalid($key, $expected);
    }
}
