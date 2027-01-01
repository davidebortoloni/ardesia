<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Support\Str;
use ReflectionAttribute;
use ReflectionNamedType;
use ReflectionParameter;

/** One expected value of a Data class, read once from its constructor. */
final readonly class Shape
{
    /** @param list<Rule> $rules */
    private function __construct(
        public string $name,
        public string $field,
        public string $type,
        public ?string $itemType,
        public bool $isNullable,
        public bool $hasDefault,
        public mixed $default,
        public array $rules,
    ) {
    }

    public static function of(ReflectionParameter $parameter): self
    {
        $type = $parameter->getType();
        $hasDefault = $parameter->isDefaultValueAvailable();
        $rules = array_map(
            static fn (ReflectionAttribute $attribute): Rule => $attribute->newInstance(),
            $parameter->getAttributes(Rule::class, ReflectionAttribute::IS_INSTANCEOF),
        );

        return new self(
            $parameter->getName(),
            Str::snake($parameter->getName()),
            $type instanceof ReflectionNamedType ? $type->getName() : 'mixed',
            ($parameter->getAttributes(ListOf::class)[0] ?? null)?->newInstance()->type,
            $parameter->allowsNull(),
            $hasDefault,
            $hasDefault ? $parameter->getDefaultValue() : null,
            $rules,
        );
    }
}
