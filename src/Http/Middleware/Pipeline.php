<?php

declare(strict_types=1);

namespace Ardesia\Http\Middleware;

use Ardesia\Container\Container;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Closure;
use Throwable;

/**
 * Runs a request through its middleware, then to its destination.
 *
 * An exception becomes a response at the layer where it was thrown, so that
 * the middleware outside of it can still save the session or add its headers.
 */
final readonly class Pipeline
{
    /** @param Closure(Throwable, Request): Response $rescue */
    public function __construct(private Container $scope, private Closure $rescue)
    {
    }

    /**
     * @param list<class-string<Middleware>|Configured> $middleware
     * @param Closure(Request): Response $destination
     */
    public function run(Request $request, array $middleware, Closure $destination): Response
    {
        // Whoever injects Request gets the version the last middleware passed on.
        $this->scope->instance(Request::class, $request);

        try {
            if ($middleware === []) {
                return $destination($request);
            }

            $current = array_shift($middleware);
            $handler = $current instanceof Configured
                ? $this->scope->make($current->class, $current->arguments)
                : $this->scope->make($current);

            return $handler->handle($request, fn (Request $next): Response => $this->run($next, $middleware, $destination));
        } catch (Throwable $exception) {
            return ($this->rescue)($exception, $request);
        }
    }
}
