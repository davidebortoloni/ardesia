<?php

declare(strict_types=1);

namespace Ardesia\Container;

use Closure;

final readonly class Binding
{
    /** @param class-string|Closure(Container): object $concrete */
    public function __construct(
        public string|Closure $concrete,
        public Lifetime $lifetime,
    ) {
    }
}
