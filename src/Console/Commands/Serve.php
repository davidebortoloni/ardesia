<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\Option;
use Ardesia\Console\Output;
use Ardesia\Foundation\Paths;

#[Command('serve', 'Run the application on this computer, for development')]
final readonly class Serve
{
    public function __invoke(
        Output $output,
        Paths $paths,
        #[Option('The address to listen on')] string $host = '127.0.0.1',
        #[Option('The port to listen on', short: 'p')] int $port = 8000,
    ): int {
        $output->line("Open {$output->color('green', "http://{$host}:{$port}")}. Press Ctrl+C to stop.");

        $process = proc_open(
            [PHP_BINARY, '-S', "{$host}:{$port}", '-t', $paths->to('public'), __DIR__.'/../server.php'],
            [STDIN, STDOUT, STDERR],
            $pipes,
            $paths->base,
            [...getenv(), 'APP_URL' => "http://{$host}:{$port}", 'PHP_CLI_SERVER_WORKERS' => '4'],
        );

        return $process === false ? 1 : proc_close($process);
    }
}
