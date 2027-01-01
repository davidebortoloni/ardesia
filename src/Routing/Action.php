<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use Ardesia\Container\Container;
use Ardesia\Container\Dependency;
use Ardesia\Http\FromRequest;
use Ardesia\Http\HttpException;
use Ardesia\Http\Request;
use BackedEnum;
use Closure;
use LogicException;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * The code behind a route. Reflection runs once, when the route is first used:
 * after that, every argument has a ready function that produces it.
 *
 * @phpstan-type Argument Closure(Container, Request, array<string, string>): mixed
 */
final readonly class Action
{
    /**
     * @param list<Argument> $arguments
     * @param class-string|null $controller
     */
    private function __construct(
        private array $arguments,
        private ?Closure $closure,
        private ?string $controller,
        private string $method,
    ) {
    }

    /** @param Closure|array{class-string, string}|class-string $action */
    public static function compile(Closure|array|string $action, RoutePattern $pattern): self
    {
        if ($action instanceof Closure) {
            return new self(self::arguments(new ReflectionFunction($action), $pattern), $action, null, '');
        }

        [$controller, $method] = is_array($action) ? $action : [$action, '__invoke'];

        if (! method_exists($controller, $method)) {
            throw new LogicException("The route [{$pattern->path}] points to [{$controller}::{$method}], which does not exist.");
        }

        return new self(self::arguments(new ReflectionMethod($controller, $method), $pattern), null, $controller, $method);
    }

    /** @param array<string, string> $parameters */
    public function run(Container $scope, Request $request, array $parameters): mixed
    {
        $arguments = [];

        foreach ($this->arguments as $argument) {
            $arguments[] = $argument($scope, $request, $parameters);
        }

        if ($this->closure !== null) {
            return ($this->closure)(...$arguments);
        }

        /** @var class-string $controller */
        $controller = $this->controller;

        return $scope->make($controller)->{$this->method}(...$arguments);
    }

    /** @return list<Argument> */
    private static function arguments(ReflectionFunctionAbstract $function, RoutePattern $pattern): array
    {
        return array_map(static fn (ReflectionParameter $parameter): Closure => self::argument($parameter, $pattern), $function->getParameters());
    }

    /** @return Argument */
    private static function argument(ReflectionParameter $parameter, RoutePattern $pattern): Closure
    {
        $dependency = Dependency::from($parameter);
        $name = $dependency->name;
        $type = $parameter->getType();
        $class = $dependency->class;

        if (array_key_exists($name, $pattern->parameters)) {
            $convert = self::converter($type instanceof ReflectionNamedType ? $type->getName() : 'string', $pattern->parameters[$name]);

            return static function (Container $scope, Request $request, array $parameters) use ($name, $convert, $dependency): mixed {
                $value = $parameters[$name] ?? null;

                return is_string($value) ? $convert($value, $scope) ?? throw HttpException::notFound() : $dependency->default;
            };
        }

        return match (true) {
            $class === Request::class => static fn (Container $scope, Request $request): Request => $request,
            $class !== null && is_a($class, FromRequest::class, true) => static fn (Container $scope, Request $request): object => $class::fromRequest($request, $scope),
            default => static fn (Container $scope): mixed => $scope->inject($dependency, $pattern->path),
        };
    }

    /** @return Closure(string, Container): mixed a null result means the value does not exist */
    private static function converter(string $type, ?string $field): Closure
    {
        return match (true) {
            $type === 'int' => static fn (string $value): ?int => filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
            $type === 'float' => static fn (string $value): ?float => filter_var($value, FILTER_VALIDATE_FLOAT, FILTER_NULL_ON_FAILURE),
            $type === 'bool' => static fn (string $value): ?bool => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            $type === 'string', $type === 'mixed' => static fn (string $value): string => $value,
            is_a($type, BackedEnum::class, true) => static fn (string $value): ?BackedEnum => self::enum($type, $value),
            is_a($type, RouteBound::class, true) => static fn (string $value, Container $scope): ?object => $type::fromRoute($value, $field, $scope),
            default => throw new LogicException("A route parameter cannot be converted to [{$type}]: implement ".RouteBound::class.'.'),
        };
    }

    /** @param class-string<BackedEnum> $enum */
    private static function enum(string $enum, string $value): ?BackedEnum
    {
        foreach ($enum::cases() as $case) {
            if ((string) $case->value === $value) {
                return $case;
            }
        }

        return null;
    }
}
