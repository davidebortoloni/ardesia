<?php

declare(strict_types=1);

namespace Ardesia\Container;

use Closure;
use ReflectionFunction;

/**
 * Builds objects from their constructor types.
 *
 * The root container lives as long as the process. Each request gets a scope()
 * of it, so per-request state can never leak into the next request.
 */
final class Container
{
    /** @var array<string, Binding> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $instances = [];

    /** @var array<string, true> */
    private array $building = [];

    /** @var list<Resettable> */
    private array $resettable = [];

    private readonly self $root;

    public function __construct(?self $root = null)
    {
        $this->root = $root ?? $this;
        $this->instances[self::class] = $this;
    }

    public function scope(): self
    {
        return new self($this->root);
    }

    public function isRoot(): bool
    {
        return $this->root === $this;
    }

    /** Clean the shared services that keep something between one request and the next. */
    public function reset(): void
    {
        foreach ($this->root->resettable as $service) {
            $service->reset();
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     * @param class-string<T>|Closure(self): T|null $concrete
     */
    public function bind(string $id, string|Closure|null $concrete = null, Lifetime $lifetime = Lifetime::Transient): void
    {
        $this->root->bindings[$id] = new Binding($concrete ?? $id, $lifetime);
        unset($this->root->instances[$id]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     * @param class-string<T>|Closure(self): T|null $concrete
     */
    public function singleton(string $id, string|Closure|null $concrete = null): void
    {
        $this->bind($id, $concrete, Lifetime::Singleton);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     * @param class-string<T>|Closure(self): T|null $concrete
     */
    public function scoped(string $id, string|Closure|null $concrete = null): void
    {
        $this->bind($id, $concrete, Lifetime::Scoped);
    }

    /**
     * Share an existing object, in this scope only when called on a scope.
     *
     * @template T of object
     *
     * @param class-string<T> $id
     * @param T $instance
     */
    public function instance(string $id, object $instance): void
    {
        $this->instances[$id] = $instance;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->root->instances[$id]) || isset($this->root->bindings[$id]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     * @param array<string, mixed> $arguments
     *
     * @return T
     */
    public function make(string $id, array $arguments = []): object
    {
        /** @var T */
        return $this->instances[$id] ?? $this->root->instances[$id] ?? $this->resolve($id, $arguments);
    }

    /**
     * Call a function, filling the parameters that were not given by name.
     *
     * @param array<string, mixed> $arguments
     * @param mixed ...$rest the values of a variadic parameter
     */
    public function call(callable $callable, array $arguments = [], mixed ...$rest): mixed
    {
        $closure = $callable(...);
        $dependencies = array_map(Dependency::from(...), new ReflectionFunction($closure)->getParameters());

        return $closure(...$this->arguments($dependencies, $arguments, 'closure'), ...$rest);
    }

    /**
     * @param list<Dependency> $dependencies
     * @param array<string, mixed> $given
     *
     * @return list<mixed>
     */
    public function arguments(array $dependencies, array $given, string $owner): array
    {
        $arguments = [];

        foreach ($dependencies as $dependency) {
            if (array_key_exists($dependency->name, $given)) {
                $arguments[] = $given[$dependency->name];
            } elseif (! $dependency->variadic) {
                $arguments[] = $this->inject($dependency, $owner);
            }
        }

        return $arguments;
    }

    /** The value the container would pass to this parameter. */
    public function inject(Dependency $dependency, string $owner): mixed
    {
        if ($dependency->resolver !== null) {
            return $dependency->resolver->resolve($this);
        }

        $class = $dependency->class;

        if ($class !== null && ($this->has($class) || (class_exists($class) && ! $dependency->hasDefault))) {
            /** @var class-string $class */
            return $this->make($class);
        }

        return match (true) {
            $dependency->hasDefault => $dependency->default,
            $dependency->nullable => null,
            $class !== null => throw ContainerException::notInstantiable($class),
            default => throw ContainerException::unresolvable($dependency->name, $owner),
        };
    }

    /** @param array<string, mixed> $arguments */
    private function resolve(string $id, array $arguments): object
    {
        $binding = $this->root->bindings[$id] ?? null;

        if ($binding === null && ! class_exists($id)) {
            throw ContainerException::notInstantiable($id);
        }

        /** @var class-string $id */
        $lifetime = $binding !== null ? $binding->lifetime : Blueprint::of($id)->lifetime;

        // Given arguments make the object specific to this call: never share it.
        return match ($arguments === [] ? $lifetime : Lifetime::Transient) {
            Lifetime::Transient => $this->build($id, $binding, $arguments),
            Lifetime::Scoped => $this->isRoot()
                ? throw ContainerException::needsScope($id)
                : $this->instances[$id] = $this->build($id, $binding, []),
            Lifetime::Singleton => $this->root->share($id, $binding),
        };
    }

    /** @param class-string $id */
    private function share(string $id, ?Binding $binding): object
    {
        $instance = $this->build($id, $binding, []);

        if ($instance instanceof Resettable && ! in_array($instance, $this->resettable, true)) {
            $this->resettable[] = $instance;
        }

        return $this->instances[$id] = $instance;
    }

    /**
     * @param class-string $id
     * @param array<string, mixed> $arguments
     */
    private function build(string $id, ?Binding $binding, array $arguments): object
    {
        if (isset($this->building[$id])) {
            throw ContainerException::circular([...array_keys($this->building), $id]);
        }

        $this->building[$id] = true;

        try {
            $concrete = $binding->concrete ?? $id;

            if ($concrete instanceof Closure) {
                return $concrete($this);
            }

            if ($concrete !== $id) {
                return $this->make($concrete, $arguments);
            }

            $blueprint = Blueprint::of($concrete);

            if (! $blueprint->instantiable) {
                throw ContainerException::notInstantiable($concrete);
            }

            return new $concrete(...$this->arguments($blueprint->dependencies, $arguments, $concrete));
        } finally {
            unset($this->building[$id]);
        }
    }
}
