<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use Ardesia\Foundation\AppConfig;

final readonly class UrlGenerator
{
    public function __construct(private RouteCollection $routes, private AppConfig $config)
    {
    }

    /** @param array<string, string|int|float> $query */
    public function to(string $path, array $query = []): string
    {
        return $this->config->url.'/'.ltrim($path, '/').($query === [] ? '' : '?'.http_build_query($query, encoding_type: PHP_QUERY_RFC3986));
    }

    /**
     * The address of a named route. Values that are not part of the path go in the query string.
     *
     * @param array<string, string|int|float> $parameters
     */
    public function route(string $name, array $parameters = []): string
    {
        $path = $this->routes->named($name)->pattern->toPath($parameters);

        return $this->to($path, $parameters);
    }
}
