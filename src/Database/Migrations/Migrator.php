<?php

declare(strict_types=1);

namespace Ardesia\Database\Migrations;

use Ardesia\Database\Connection;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;
use Closure;
use LogicException;

/**
 * Runs the migration files that have not run yet, in the order of their names.
 */
final readonly class Migrator
{
    private const string TABLE = 'migrations';

    private Schema $schema;

    /** @param list<string> $directories */
    public function __construct(private Connection $connection, private array $directories)
    {
        $this->schema = new Schema($connection);
    }

    /**
     * @param (Closure(string): void)|null $done called with the name of each migration
     *
     * @return list<string> what ran
     */
    public function run(?Closure $done = null): array
    {
        // Two deploys at the same time must not run the same migration twice.
        return $this->connection->exclusively('ardesia.migrations', function () use ($done): array {
            $this->prepare();
            $files = array_diff_key($this->files(), $this->ran());
            $batch = (int) ($this->lastBatch() ?? 0) + 1;

            foreach ($files as $name => $file) {
                $this->apply(function () use ($name, $file, $batch): void {
                    self::load($file)->up($this->schema);
                    $this->connection->table(self::TABLE)->insert(['name' => $name, 'batch' => $batch]);
                });

                if ($done !== null) {
                    $done($name);
                }
            }

            return array_keys($files);
        });
    }

    /**
     * Undo what the last run() did, newest first.
     *
     * @param (Closure(string): void)|null $done
     *
     * @return list<string>
     */
    public function rollback(?Closure $done = null): array
    {
        return $this->connection->exclusively('ardesia.migrations', function () use ($done): array {
            $this->prepare();
            $files = $this->files();
            $last = $this->lastBatch();
            $names = array_reverse(array_keys(array_filter($this->ran(), static fn (int $batch): bool => $batch === $last)));

            foreach ($names as $name) {
                $file = $files[$name] ?? throw new LogicException("The file of the migration [{$name}] is missing.");
                $this->apply(function () use ($name, $file): void {
                    self::load($file)->down($this->schema);
                    $this->connection->table(self::TABLE)->where('name', $name)->delete();
                });

                if ($done !== null) {
                    $done($name);
                }
            }

            return $names;
        });
    }

    /**
     * Delete every table and start again.
     *
     * @param (Closure(string): void)|null $done
     *
     * @return list<string>
     */
    public function fresh(?Closure $done = null): array
    {
        $this->schema->dropAll();

        return $this->run($done);
    }

    /** @return array<string, int|null> every migration, with the batch that ran it */
    public function status(): array
    {
        $ran = $this->schema->hasTable(self::TABLE) ? $this->ran() : [];

        return array_map(static fn (): ?int => null, $this->files())
            |> (static fn (array $files): array => array_replace($files, $ran));
    }

    private function prepare(): void
    {
        if (! $this->schema->hasTable(self::TABLE)) {
            $this->schema->create(self::TABLE, static function (Table $table): void {
                $table->id();
                $table->string('name')->unique();
                $table->integer('batch');
            });
        }
    }

    /** @param Closure(): void $step */
    private function apply(Closure $step): void
    {
        $this->schema->hasTransactions() ? $this->connection->transaction($step) : $step();
    }

    /** @return array<string, int> */
    private function ran(): array
    {
        $batches = [];

        foreach ($this->connection->table(self::TABLE)->orderBy('id')->rows() as $row) {
            if (is_string($row['name']) && is_int($row['batch'])) {
                $batches[$row['name']] = $row['batch'];
            }
        }

        return $batches;
    }

    private function lastBatch(): ?int
    {
        $batch = $this->connection->table(self::TABLE)->max('batch');

        return is_int($batch) ? $batch : null;
    }

    /** @return array<string, string> the name of each migration and its file */
    private function files(): array
    {
        $files = [];

        foreach ($this->directories as $directory) {
            foreach (glob(rtrim($directory, '/').'/*.php') ?: [] as $file) {
                $files[basename($file, '.php')] = $file;
            }
        }

        ksort($files);

        return $files;
    }

    private static function load(string $file): Migration
    {
        $migration = require $file;

        return $migration instanceof Migration
            ? $migration
            : throw new LogicException("The file [{$file}] must return a migration.");
    }
}
