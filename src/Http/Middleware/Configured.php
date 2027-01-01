<?php

declare(strict_types=1);

namespace Ardesia\Http\Middleware;

/**
 * A middleware class with some of its constructor arguments already chosen.
 */
final readonly class Configured
{
    /**
     * @param class-string<Middleware> $class
     * @param array<string, mixed> $arguments
     */
    public function __construct(public string $class, public array $arguments)
    {
    }
}
