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
     * The address of a named route. Values that are not part of the path go in
     * the query string. A model gives its key, or the column the route names.
     *
     * @param array<string, string|int|float|RouteBound> $parameters
     */
    public function route(string $name, array $parameters = []): string
    {
        $pattern = $this->routes->named($name)->pattern;
        $values = [];

        foreach ($parameters as $parameter => $value) {
            $values[$parameter] = $value instanceof RouteBound ? $value->toRoute($pattern->parameters[$parameter] ?? null) : $value;
        }

        return $this->to($pattern->toPath($values), $values);
    }

    /** What the links of a page need: without the host they work from every address the page is opened with. */
    public static function withoutHost(string $url): string
    {
        return preg_replace('#^[a-z]+://[^/?]+#i', '', $url) ?: '/';
    }
}
