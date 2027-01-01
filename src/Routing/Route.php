<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use Ardesia\Http\Method;
use Ardesia\Http\Middleware\Configured;
use Ardesia\Http\Middleware\Middleware;
use Closure;

final class Route
{
    public private(set) ?string $name = null;

    /** @var array<string, string> */
    public private(set) array $constraints = [];

    public readonly RoutePattern $pattern;

    private ?Action $compiled = null;

    /**
     * @param non-empty-list<Method> $methods
     * @param Closure|array{class-string, string}|class-string $action
     * @param list<class-string<Middleware>|Configured> $middleware
     */
    public function __construct(
        public readonly array $methods,
        string $path,
        private readonly Closure|array|string $action,
        public private(set) array $middleware = [],
        private readonly string $namePrefix = '',
    ) {
        $this->pattern = RoutePattern::parse($path);
    }

    public Action $handler {
        get => $this->compiled ??= Action::compile($this->action, $this->pattern);
    }

    /** What the route runs, as text for lists. */
    public string $target {
        get => match (true) {
            is_array($this->action) => implode('::', $this->action),
            is_string($this->action) => $this->action,
            default => 'closure',
        };
    }

    public function name(string $name): self
    {
        $this->name = $this->namePrefix.$name;

        return $this;
    }

    /** @param class-string<Middleware>|Configured ...$middleware */
    public function middleware(string|Configured ...$middleware): self
    {
        $this->middleware = [...$this->middleware, ...array_values($middleware)];

        return $this;
    }

    /** Accept the parameter only when it matches the regular expression. */
    public function where(string $parameter, string $regex): self
    {
        $this->constraints[$parameter] = $regex;

        return $this;
    }

    public function whereNumber(string ...$parameters): self
    {
        foreach ($parameters as $parameter) {
            $this->where($parameter, '[0-9]+');
        }

        return $this;
    }
}
