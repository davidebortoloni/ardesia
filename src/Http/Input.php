<?php

declare(strict_types=1);

namespace Ardesia\Http;

/**
 * Read-only, typed access to untrusted values. Dots reach nested values.
 */
final readonly class Input
{
    /** @param array<array-key, mixed> $values */
    public function __construct(private array $values)
    {
    }

    /** @return array<array-key, mixed> */
    public function all(): array
    {
        return $this->values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->values)) {
            return $this->values[$key];
        }

        $value = $this->values;

        foreach (explode('.', $key) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    public function has(string $key): bool
    {
        return $this->get($key, $this) !== $this;
    }

    /** @return ($default is null ? string|null : string) */
    public function string(string $key, ?string $default = null): ?string
    {
        $value = $this->get($key);

        return is_scalar($value) ? (string) $value : $default;
    }

    /** @return ($default is null ? int|null : int) */
    public function int(string $key, ?int $default = null): ?int
    {
        $value = filter_var($this->get($key), FILTER_VALIDATE_INT);

        return $value === false ? $default : $value;
    }

    /** @return ($default is null ? float|null : float) */
    public function float(string $key, ?float $default = null): ?float
    {
        $value = filter_var($this->get($key), FILTER_VALIDATE_FLOAT);

        return $value === false ? $default : $value;
    }

    public function bool(string $key, bool $default = false): bool
    {
        return filter_var($this->get($key), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;
    }
}
