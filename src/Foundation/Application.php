<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Ardesia\Console\Kernel as ConsoleKernel;
use Ardesia\Console\Output;
use Ardesia\Container\Container;
use Ardesia\Http\HttpException;
use Ardesia\Http\Kernel;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Ardesia\Http\Sapi;
use Throwable;

/**
 * The application: started once, then ready for as many requests as it gets.
 */
final readonly class Application
{
    /** A worker is replaced after this many requests, so that a slow memory leak never adds up. */
    private const int REQUESTS_PER_WORKER = 1000;

    public function __construct(public Container $container, private Kernel $kernel)
    {
    }

    public static function configure(string $basePath): ApplicationBuilder
    {
        return new ApplicationBuilder(new Paths($basePath));
    }

    public function handle(Request $request): Response
    {
        return $this->kernel->handle($request);
    }

    /**
     * Run a command and return its exit code.
     *
     * @param list<string> $arguments the command line, without the name of the script
     */
    public function console(array $arguments, Output $output = new Output()): int
    {
        return $this->container->make(ExceptionHandler::class)->strictly(
            fn (): int => $this->container->make(ConsoleKernel::class)->run($arguments, $output),
        );
    }

    /**
     * Serve the current request, or keep serving when PHP runs as a worker.
     * The same public/index.php works in both cases.
     */
    public function run(): void
    {
        $this->container->make(ExceptionHandler::class)->strictly($this->listen(...));
    }

    private function listen(): void
    {
        if (! function_exists('frankenphp_handle_request') || ! isset($_SERVER['FRANKENPHP_WORKER'])) {
            $this->serve();

            return;
        }

        ignore_user_abort(true);
        $serve = $this->serve(...);
        $requests = (int) (getenv('WORKER_REQUESTS') ?: self::REQUESTS_PER_WORKER);

        for ($count = 0; $count < $requests && frankenphp_handle_request($serve); $count++) {
        }
    }

    private function serve(): void
    {
        try {
            $response = $this->handle(Sapi::request());
        } catch (HttpException $exception) {
            $response = Response::text($exception->getMessage(), $exception->status);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $response = Response::text(Response::reason(500), 500);
        }

        Sapi::send($response);
    }
}
