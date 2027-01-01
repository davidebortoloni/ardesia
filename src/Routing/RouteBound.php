<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use Ardesia\Container\Container;

/**
 * A class that can be found from a route parameter. Null answers 404.
 */
interface RouteBound
{
    public static function fromRoute(string $value, ?string $field, Container $container): ?static;
}
