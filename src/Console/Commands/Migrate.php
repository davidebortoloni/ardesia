<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\ConsoleException;
use Ardesia\Console\Option;
use Ardesia\Console\Output;
use Ardesia\Container\Container;
use Ardesia\Database\Migrations\Migrator;
use Ardesia\Database\Seeder;
use Ardesia\Foundation\AppConfig;
use Ardesia\Foundation\Environment;

#[Command('migrate', 'Bring the database up to date')]
final readonly class Migrate
{
    public function __invoke(
        Output $output,
        Migrator $migrator,
        AppConfig $config,
        Container $container,
        #[Option('Delete every table first')] bool $fresh = false,
        #[Option('Fill the database with the seeder afterwards')] bool $seed = false,
        #[Option('Do not ask for confirmation in production')] bool $force = false,
    ): void {
        $production = $config->environment === Environment::Production;

        if ($production && ! $force && ! $output->confirm($fresh ? 'This DELETES EVERY TABLE of a production database. Continue?' : 'This is the production database. Continue?')) {
            throw new ConsoleException('Nothing was changed. In a script, use --force.');
        }

        $done = $fresh ? $migrator->fresh($output->success(...)) : $migrator->run($output->success(...));

        if ($done === []) {
            $output->line('The database is already up to date.');
        }

        if ($seed) {
            Seed::run($container, $output, Seeder::DEFAULT);
        }
    }
}
