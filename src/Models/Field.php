<?php

declare(strict_types=1);

namespace Ardesia\Models;

use Closure;

/** One column of a model. */
final readonly class Field
{
    /** @param (Closure(mixed): mixed)|null $read turns the column into the property */
    public function __construct(
        public string $property,
        public string $column,
        public bool $isComputed,
        public bool $isJson,
        public ?Cast $cast,
        public ?Closure $read,
    ) {
    }

    public function toDatabase(mixed $value): mixed
    {
        return match (true) {
            $value === null => null,
            $this->cast !== null => $this->cast->toDatabase($value),
            $this->isJson => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
            default => $value,
        };
    }
}
