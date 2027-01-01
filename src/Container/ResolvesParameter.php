<?php

declare(strict_types=1);

namespace Ardesia\Container;

/**
 * Implement this on a parameter attribute to decide the injected value.
 */
interface ResolvesParameter
{
    public function resolve(Container $container): mixed;
}
