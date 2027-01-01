<?php

declare(strict_types=1);

namespace Ardesia\Http;

use Ardesia\Container\Container;
use Ardesia\Foundation\ExceptionHandler;
use Ardesia\Http\Middleware\Configured;
use Ardesia\Http\Middleware\Middleware;
use Ardesia\Http\Middleware\Pipeline;
use Ardesia\Routing\RouteCollection;
use Ardesia\Routing\RouteMatch;
use JsonSerializable;
use LogicException;
use Stringable;
use Throwable;

/**
 * From a request to a response. Nothing that happens here outlives the scope.
 */
final readonly class Kernel
{
    /** @param list<class-string<Middleware>|Configured> $middleware */
    public function __construct(
        private Container $container,
        private RouteCollection $routes,
        private ExceptionHandler $exceptions,
        private array $middleware = [],
    ) {
    }

    public function handle(Request $request): Response
    {
        $scope = $this->container->scope();
        $pipeline = new Pipeline($scope);

        try {
            $response = $pipeline->run($request, $this->middleware, fn (Request $request): Response => $this->dispatch($pipeline, $scope, $request));
        } catch (Throwable $exception) {
            $response = $this->failed($exception, $request);
        } finally {
            $this->container->reset();
        }

        return $request->method === Method::Head ? $response->withoutBody() : $response;
    }

    /**
     * Errors become responses in here, so that the global middleware can still
     * add its headers and cookies to an error page.
     */
    private function dispatch(Pipeline $pipeline, Container $scope, Request $request): Response
    {
        try {
            $match = $this->routes->match($request->method, $request->path);
            $scope->instance(RouteMatch::class, $match);

            return $pipeline->run($request, $match->route->middleware, static fn (Request $request): Response => self::toResponse(
                $match->route->handler->run($scope, $request, $match->parameters),
                $request,
            ));
        } catch (Throwable $exception) {
            return $this->failed($exception, $request);
        }
    }

    private function failed(Throwable $exception, Request $request): Response
    {
        $this->exceptions->report($exception);

        return $this->exceptions->toResponse($exception, $request);
    }

    private static function toResponse(mixed $result, Request $request): Response
    {
        return match (true) {
            $result instanceof Response => $result,
            $result instanceof Responsable => $result->toResponse($request),
            $result === null => Response::noContent(),
            is_array($result), $result instanceof JsonSerializable => Response::json($result),
            is_string($result), $result instanceof Stringable => Response::html((string) $result),
            is_scalar($result) => Response::json($result),
            default => throw new LogicException('A route returned ['.get_debug_type($result).'], which cannot become a response.'),
        };
    }
}
