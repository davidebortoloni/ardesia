<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\ConsoleException;
use Ardesia\Console\Option;
use Ardesia\Console\Output;
use Ardesia\Database\Migrations\Migrator;
use Ardesia\Foundation\AppConfig;
use Ardesia\Foundation\Environment;

#[Command('migrate:rollback', 'Undo the migrations of the last run')]
final readonly class MigrateRollback
{
    public function __invoke(Output $output, Migrator $migrator, AppConfig $config, #[Option('Do not ask for confirmation in production')] bool $force = false): void
    {
        if ($config->environment === Environment::Production && ! $force && ! $output->confirm('This can delete data of the production database. Continue?')) {
            throw new ConsoleException('Nothing was changed. In a script, use --force.');
        }

        if ($migrator->rollback($output->success(...)) === []) {
            $output->line('There is nothing to undo.');
        }
    }
}
