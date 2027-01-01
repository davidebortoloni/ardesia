<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Database\Migrations\Migrator;

#[Command('migrate:status', 'Show which migrations have run')]
final readonly class MigrateStatus
{
    public function __invoke(Output $output, Migrator $migrator): void
    {
        $status = $migrator->status();

        $output->table(['Migration', 'Batch'], array_map(
            static fn (string $name, ?int $batch): array => [$name, $batch ?? 'not run yet'],
            array_keys($status),
            $status,
        ));
    }
}
