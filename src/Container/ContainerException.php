<?php

declare(strict_types=1);

namespace Ardesia\Container;

use LogicException;

final class ContainerException extends LogicException
{
    public static function notInstantiable(string $id): self
    {
        return new self("[{$id}] cannot be built: it is not a concrete class and nothing is bound to it.");
    }

    public static function needsScope(string $id): self
    {
        return new self("[{$id}] is scoped, but it was requested outside a scope. A singleton cannot depend on a scoped service.");
    }

    public static function unresolvable(string $parameter, string $owner): self
    {
        return new self("Parameter \${$parameter} of [{$owner}] has no class type, no default and no given value.");
    }

    /** @param list<string> $chain */
    public static function circular(array $chain): self
    {
        return new self('Circular dependency: '.implode(' -> ', $chain).'.');
    }
}
