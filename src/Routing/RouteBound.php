<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use Ardesia\Container\Container;

/**
 * A class that can be found from a route parameter. Null answers 404.
 */
interface RouteBound
{
    /** What goes in the address to find this object again. */
    public function toRoute(?string $field): string;

    public static function fromRoute(string $value, ?string $field, Container $container): ?static;
}
