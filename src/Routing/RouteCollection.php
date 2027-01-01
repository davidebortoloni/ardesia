<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use Ardesia\Http\HttpException;
use Ardesia\Http\Method;
use LogicException;

/**
 * Finds the route of a request: fixed paths with one array lookup, the others
 * with one combined regular expression for every 50 routes.
 */
final class RouteCollection
{
    private const int CHUNK = 50;

    /** @var list<Route> */
    private array $routes = [];

    /** @var array<string, array<string, Route>>|null */
    private ?array $static = null;

    /** @var array<string, list<array{regex: string, routes: list<Route>}>> */
    private array $dynamic = [];

    /** @var array<string, Route> */
    private array $named = [];

    public function add(Route $route): Route
    {
        $this->routes[] = $route;
        $this->static = null;

        return $route;
    }

    /** @return list<Route> */
    public function all(): array
    {
        return $this->routes;
    }

    public function named(string $name): Route
    {
        $this->compile();

        return $this->named[$name] ?? throw new LogicException("No route is named [{$name}].");
    }

    public function match(Method $method, string $path): RouteMatch
    {
        $this->compile();
        $path = rtrim($path, '/') ?: '/';

        $match = $this->find($method, $path) ?? ($method === Method::Head ? $this->find(Method::Get, $path) : null);

        if ($match !== null) {
            return $match;
        }

        $allowed = array_values(array_filter(Method::cases(), fn (Method $other): bool => $this->find($other, $path) !== null));

        throw $allowed === []
            ? HttpException::notFound()
            : HttpException::methodNotAllowed(array_column($allowed, 'value'));
    }

    private function find(Method $method, string $path): ?RouteMatch
    {
        $route = $this->static[$method->value][$path] ?? $this->static[$method->value][rawurldecode($path)] ?? null;

        if ($route !== null) {
            return new RouteMatch($route);
        }

        foreach ($this->dynamic[$method->value] ?? [] as $chunk) {
            if (preg_match($chunk['regex'], $path, $match) !== 1) {
                continue;
            }

            $route = $chunk['routes'][(int) $match['MARK']];
            $parameters = [];

            foreach (array_keys($route->pattern->parameters) as $index => $name) {
                if (($match[$index + 1] ?? '') !== '') {
                    $parameters[$name] = rawurldecode($match[$index + 1]);
                }
            }

            return new RouteMatch($route, $parameters);
        }

        return null;
    }

    private function compile(): void
    {
        if ($this->static !== null) {
            return;
        }

        $this->static = $this->dynamic = $this->named = [];
        $dynamic = [];

        foreach ($this->routes as $route) {
            if ($route->name !== null) {
                $this->named[$route->name] = $route;
            }

            foreach ($route->methods as $method) {
                if ($route->pattern->isStatic()) {
                    $this->static[$method->value][$route->pattern->path] ??= $route;
                } else {
                    $dynamic[$method->value][] = $route;
                }
            }
        }

        foreach ($dynamic as $method => $routes) {
            foreach (array_chunk($routes, self::CHUNK) as $chunk) {
                $alternatives = array_map(
                    static fn (Route $route, int $index): string => $route->pattern->toRegex($route->constraints)."(*MARK:{$index})",
                    $chunk,
                    array_keys($chunk),
                );

                $this->dynamic[$method][] = ['regex' => '~^(?|'.implode('|', $alternatives).')$~D', 'routes' => $chunk];
            }
        }
    }
}
