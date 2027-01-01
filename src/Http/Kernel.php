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
use Ardesia\View\View;
use Ardesia\View\Views;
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
        $request = self::withFormMethod($request);
        $scope = $this->container->scope();
        $pipeline = new Pipeline($scope, fn (Throwable $exception, Request $request): Response => $this->failed($exception, $request, $scope));

        try {
            $response = $pipeline->run($request, $this->middleware, fn (Request $request): Response => $this->dispatch($pipeline, $scope, $request));
        } finally {
            $this->container->reset();
        }

        return $request->method === Method::Head ? $response->withoutBody() : $response;
    }

    private function dispatch(Pipeline $pipeline, Container $scope, Request $request): Response
    {
        $match = $this->routes->match($request->method, $request->path);
        $scope->instance(RouteMatch::class, $match);

        return $pipeline->run($request, $match->route->middleware, static fn (Request $request): Response => self::toResponse(
            $match->route->handler->run($scope, $request, $match->parameters),
            $request,
            $scope,
        ));
    }

    private function failed(Throwable $exception, Request $request, Container $scope): Response
    {
        $this->exceptions->report($exception);

        return $this->exceptions->toResponse($exception, $request, $scope);
    }

    /** Browsers send forms only with GET and POST, so a field of the form can name the other methods. */
    private static function withFormMethod(Request $request): Request
    {
        $method = $request->method === Method::Post && ! $request->isJson() ? Method::tryFrom(strtoupper($request->input->string('_method', ''))) : null;

        return in_array($method, [Method::Put, Method::Patch, Method::Delete], true) ? $request->withMethod($method) : $request;
    }

    private static function toResponse(mixed $result, Request $request, Container $scope): Response
    {
        return match (true) {
            $result instanceof Response => $result,
            $result instanceof View => Response::html($scope->make(Views::class)->render($result)),
            $result instanceof Responsable => $result->toResponse($request),
            $result === null => Response::noContent(),
            is_array($result), $result instanceof JsonSerializable => Response::json($result),
            is_string($result), $result instanceof Stringable => Response::html((string) $result),
            is_scalar($result) => Response::json($result),
            default => throw new LogicException('A route returned ['.get_debug_type($result).'], which cannot become a response.'),
        };
    }
}
