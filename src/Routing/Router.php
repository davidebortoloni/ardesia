<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use Ardesia\Http\Method;
use Ardesia\Http\Middleware\Configured;
use Ardesia\Http\Middleware\Middleware;
use Ardesia\Http\Response;
use Closure;

/**
 * Registers routes. prefix(), middleware() and name() return a new router, so
 * a group can never change the routes around it.
 *
 * @phpstan-type RouteAction Closure|array{class-string, string}|class-string
 */
final readonly class Router
{
    /** @param list<class-string<Middleware>|Configured> $middleware */
    public function __construct(
        private RouteCollection $routes,
        private string $prefix = '',
        private array $middleware = [],
        private string $name = '',
    ) {
    }

    /** @param RouteAction $action */
    public function get(string $path, Closure|array|string $action): Route
    {
        return $this->match([Method::Get], $path, $action);
    }

    /** @param RouteAction $action */
    public function post(string $path, Closure|array|string $action): Route
    {
        return $this->match([Method::Post], $path, $action);
    }

    /** @param RouteAction $action */
    public function put(string $path, Closure|array|string $action): Route
    {
        return $this->match([Method::Put], $path, $action);
    }

    /** @param RouteAction $action */
    public function patch(string $path, Closure|array|string $action): Route
    {
        return $this->match([Method::Patch], $path, $action);
    }

    /** @param RouteAction $action */
    public function delete(string $path, Closure|array|string $action): Route
    {
        return $this->match([Method::Delete], $path, $action);
    }

    /**
     * @param non-empty-list<Method> $methods
     * @param RouteAction $action
     */
    public function match(array $methods, string $path, Closure|array|string $action): Route
    {
        return $this->routes->add(new Route($methods, self::join($this->prefix, $path), $action, $this->middleware, $this->name));
    }

    public function redirect(string $from, string $to, int $status = 302): Route
    {
        return $this->get($from, static fn (): Response => Response::redirect($to, $status));
    }

    public function prefix(string $prefix): self
    {
        return new self($this->routes, self::join($this->prefix, $prefix), $this->middleware, $this->name);
    }

    /** @param class-string<Middleware>|Configured ...$middleware */
    public function middleware(string|Configured ...$middleware): self
    {
        return new self($this->routes, $this->prefix, [...$this->middleware, ...array_values($middleware)], $this->name);
    }

    public function name(string $prefix): self
    {
        return new self($this->routes, $this->prefix, $this->middleware, $this->name.$prefix);
    }

    /** @param Closure(self): void $routes */
    public function group(Closure $routes): void
    {
        $routes($this);
    }

    /**
     * The five routes of a JSON resource: index, store, show, update, destroy.
     * The parameter is the singular name you pass, as in {post}.
     *
     * @param class-string $controller
     * @param list<string> $only
     */
    public function resource(string $path, string $parameter, string $controller, array $only = ['index', 'store', 'show', 'update', 'destroy']): void
    {
        $item = "{$path}/{{$parameter}}";
        $router = $this->name(trim(str_replace('/', '.', $path), '.').'.');

        foreach ($only as $method) {
            match ($method) {
                'index' => $router->get($path, [$controller, 'index'])->name('index'),
                'store' => $router->post($path, [$controller, 'store'])->name('store'),
                'show' => $router->get($item, [$controller, 'show'])->name('show'),
                'update' => $router->match([Method::Put, Method::Patch], $item, [$controller, 'update'])->name('update'),
                'destroy' => $router->delete($item, [$controller, 'destroy'])->name('destroy'),
                default => throw new \LogicException("[{$method}] is not a resource action."),
            };
        }
    }

    private static function join(string $prefix, string $path): string
    {
        return '/'.trim(trim($prefix, '/').'/'.trim($path, '/'), '/');
    }
}
