<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Ardesia\Http\HttpException;
use Ardesia\Http\Request;
use Ardesia\Http\Responsable;
use Ardesia\Http\Response;
use Ardesia\Log\Logger;
use Closure;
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

    public function __construct(private readonly Logger $logger, private readonly AppConfig $config)
    {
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

    public function toResponse(Throwable $exception, Request $request): Response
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
        $response = $request->wantsJson() || $request->isJson() ? $this->json($exception, $http) : $this->html($exception, $http);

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

    private function html(Throwable $exception, HttpException $http): Response
    {
        return Response::html(
            $this->showsDetails($exception) ? ErrorPage::debug($exception, $http->status) : ErrorPage::plain($http->status, $http->getMessage()),
            $http->status,
        );
    }

    /** Details can contain paths, queries and data: only in debug, and only for real failures. */
    private function showsDetails(Throwable $exception): bool
    {
        return $this->config->debug && ! $exception instanceof HttpException;
    }
}
