<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Config\Env;
use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Database\DatabaseConfig;
use Ardesia\Foundation\AppConfig;
use Ardesia\Foundation\Paths;
use Ardesia\Foundation\Version;

#[Command('about', 'Show how this application is set up')]
final readonly class About
{
    public function __invoke(Output $output, AppConfig $app, DatabaseConfig $database, Paths $paths, Env $env): void
    {
        $default = $database->connection($database->default);

        $output->table(['Setting', 'Value'], [
            ['Application', $app->name],
            ['Environment', $app->environment->value],
            ['Debug', $app->debug ? 'on' : 'off'],
            ['Address', $app->url],
            ['Key', $app->key === '' ? 'missing: run key:generate' : 'set'],
            ['Database', "{$default->driver->value} ({$default->database})"],
            ['Folder', $paths->base],
            ['Ardesia', Version::CURRENT],
            ['PHP', PHP_VERSION],
        ]);
    }
}
