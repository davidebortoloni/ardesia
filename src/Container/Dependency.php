<?php

declare(strict_types=1);

namespace Ardesia\Container;

use ReflectionAttribute;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * What the container needs to know about one parameter, read once by reflection.
 */
final readonly class Dependency
{
    private function __construct(
        public string $name,
        public ?string $class,
        public bool $nullable,
        public bool $variadic,
        public bool $hasDefault,
        public mixed $default,
        public ?ResolvesParameter $resolver,
    ) {
    }

    public static function from(ReflectionParameter $parameter): self
    {
        $type = $parameter->getType();
        $attribute = $parameter->getAttributes(ResolvesParameter::class, ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
        $hasDefault = $parameter->isDefaultValueAvailable();

        return new self(
            name: $parameter->getName(),
            class: $type instanceof ReflectionNamedType && ! $type->isBuiltin() ? $type->getName() : null,
            nullable: $parameter->allowsNull(),
            variadic: $parameter->isVariadic(),
            hasDefault: $hasDefault,
            default: $hasDefault ? $parameter->getDefaultValue() : null,
            resolver: $attribute?->newInstance(),
        );
    }
}
