<?php

declare(strict_types=1);

namespace Ardesia\Testing;

use Ardesia\Database\Database;
use Ardesia\Database\DatabaseConfig;
use Ardesia\Database\Migrations\Migrator;
use Ardesia\Foundation\Application;

/** @internal The database of the tests: migrated once, then shared by all of them. */
final class TestDatabase
{
    private static ?Database $database = null;

    private static ?DatabaseConfig $config = null;

    public static function start(Application $app): void
    {
        $config = $app->container->make(DatabaseConfig::class);

        // A connection with other settings is another database.
        if (self::$database === null || $config != self::$config) {
            $app->container->make(Migrator::class)->fresh();
            self::$database = $app->container->make(Database::class);
            self::$config = $config;
        }

        $app->container->instance(Database::class, self::$database);
        self::$database->connection()->startTest();
    }
}
