<?php

declare(strict_types=1);

namespace Ardesia\Container;

use ReflectionClass;

/**
 * How to build a class. Computed once per process, then reused by every scope.
 */
final class Blueprint
{
    /** @var array<class-string, self> */
    private static array $cache = [];

    /** @param list<Dependency> $dependencies */
    private function __construct(
        public readonly bool $instantiable,
        public readonly Lifetime $lifetime,
        public readonly array $dependencies,
    ) {
    }

    /** @param class-string $class */
    public static function of(string $class): self
    {
        return self::$cache[$class] ??= self::read(new ReflectionClass($class));
    }

    /** @param ReflectionClass<object> $class */
    private static function read(ReflectionClass $class): self
    {
        return new self(
            instantiable: $class->isInstantiable(),
            lifetime: match (true) {
                $class->getAttributes(Singleton::class) !== [] => Lifetime::Singleton,
                $class->getAttributes(Scoped::class) !== [] => Lifetime::Scoped,
                default => Lifetime::Transient,
            },
            dependencies: array_map(Dependency::from(...), $class->getConstructor()?->getParameters() ?? []),
        );
    }
}
