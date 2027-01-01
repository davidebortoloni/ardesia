<?php

declare(strict_types=1);

namespace Ardesia\Http;

use InvalidArgumentException;

/**
 * HTTP headers: names are case-insensitive, one name may have many values.
 */
final class Headers
{
    /** @var array<string, list<string>> */
    private array $values = [];

    /** @param array<string, string|list<string>> $headers */
    public function __construct(array $headers = [])
    {
        foreach ($headers as $name => $value) {
            $this->set($name, $value);
        }
    }

    public function get(string $name): ?string
    {
        return $this->values[strtolower($name)][0] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->values[strtolower($name)]);
    }

    /** @param string|list<string> $value */
    public function set(string $name, string|array $value): void
    {
        $values = is_array($value) ? $value : [$value];

        foreach ($values as $line) {
            self::guard($name, $line);
        }

        $this->values[strtolower($name)] = $values;
    }

    public function add(string $name, string $value): void
    {
        self::guard($name, $value);
        $this->values[strtolower($name)][] = $value;
    }

    public function remove(string $name): void
    {
        unset($this->values[strtolower($name)]);
    }

    /** @return array<string, list<string>> */
    public function all(): array
    {
        return $this->values;
    }

    /** A line break inside a header would let its author write other headers. */
    private static function guard(string $name, string $value): void
    {
        if (strpbrk($name.$value, "\r\n\0") !== false) {
            throw new InvalidArgumentException("The header [{$name}] contains a line break.");
        }
    }
}
