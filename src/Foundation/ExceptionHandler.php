<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Ardesia\Container\Container;
use Ardesia\Http\HttpException;
use Ardesia\Http\Request;
use Ardesia\Http\Responsable;
use Ardesia\Http\Response;
use Ardesia\Log\Logger;
use Ardesia\View\Views;
use Closure;
use ErrorException;
use Throwable;

/**
 * Turns an exception into a log line and an answer.
 */
final class ExceptionHandler
{
    /** @var array<class-string<Throwable>, Closure(Throwable, Request): Response> */
    private array $renderers = [];

    /** @var list<class-string<Throwable>> */
    private array $ignored = [HttpException::class];

    public function __construct(private readonly Logger $logger, private readonly AppConfig $config, private readonly Paths $paths)
    {
    }

    /**
     * A warning is a mistake like the others: reading a missing variable stops
     * there, instead of going on with null. Deprecations only go in the log.
     *
     * @template T
     *
     * @param Closure(): T $run
     *
     * @return T
     */
    public function strictly(Closure $run): mixed
    {
        $reporting = error_reporting(E_ALL);
        set_error_handler(function (int $level, string $message, string $file, int $line): bool {
            if ((error_reporting() & $level) === 0) {
                return true;
            }

            if (in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
                $this->logger->warning($message, ['file' => "{$file}:{$line}"]);

                return true;
            }

            throw new ErrorException($message, 0, $level, $file, $line);
        });

        try {
            return $run();
        } finally {
            restore_error_handler();
            error_reporting($reporting);
        }
    }

    /**
     * @template T of Throwable
     *
     * @param class-string<T> $exception
     * @param Closure(T, Request): Response $renderer
     */
    public function render(string $exception, Closure $renderer): void
    {
        /** @var Closure(Throwable, Request): Response $renderer */
        $this->renderers[$exception] = $renderer;
    }

    /** @param class-string<Throwable> $exception */
    public function ignore(string $exception): void
    {
        $this->ignored[] = $exception;
    }

    public function report(Throwable $exception): void
    {
        $ignored = array_any($this->ignored, static fn (string $class): bool => $exception instanceof $class);

        if (! $ignored || ($exception instanceof HttpException && $exception->status >= 500)) {
            $this->logger->error($exception->getMessage(), ['exception' => $exception]);
        }
    }

    public function toResponse(Throwable $exception, Request $request, ?Container $scope = null): Response
    {
        foreach ($this->renderers as $class => $renderer) {
            if ($exception instanceof $class) {
                return $renderer($exception, $request);
            }
        }

        if ($exception instanceof Responsable) {
            return $exception->toResponse($request);
        }

        $http = $exception instanceof HttpException ? $exception : new HttpException(500, previous: $exception);
        $response = $request->wantsJson() || $request->isJson() ? $this->json($exception, $http) : $this->html($exception, $http, $request, $scope);

        foreach ($http->headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    private function json(Throwable $exception, HttpException $http): Response
    {
        $details = $this->showsDetails($exception) ? [
            'message' => $exception->getMessage(),
            'exception' => $exception::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => explode("\n", $exception->getTraceAsString()),
        ] : ['message' => $http->getMessage()];

        return Response::json($details, $http->status);
    }

    private function html(Throwable $exception, HttpException $http, Request $request, ?Container $scope): Response
    {
        $page = $this->showsDetails($exception)
            ? ErrorPage::debug($exception, $http->status, $request, $this->paths->base)
            : $this->custom($http, $scope) ?? ErrorPage::plain($http->status, $http->getMessage());

        return Response::html($page, $http->status);
    }

    /** The page of the application: views/errors/404.chalk.php, or views/errors/error.chalk.php for every status. */
    private function custom(HttpException $http, ?Container $scope): ?string
    {
        try {
            $views = $scope?->make(Views::class);
            $name = array_find(["errors.{$http->status}", 'errors.error'], static fn (string $name): bool => $views?->exists($name) === true);

            return $name === null ? null : $views?->render($name, status: $http->status, message: $http->getMessage());
        } catch (Throwable $exception) {
            // A mistake in the error page must not hide the page with the first error.
            $this->report($exception);

            return null;
        }
    }

    /** Details can contain paths, queries and data: only in debug, and only for real failures. */
    private function showsDetails(Throwable $exception): bool
    {
        return $this->config->debug && ! $exception instanceof HttpException;
    }
}
