<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Ardesia\Config\Env;
use Ardesia\Console\Commands;
use Ardesia\Console\Kernel as ConsoleKernel;
use Ardesia\Container\Container;
use Ardesia\Database\Database;
use Ardesia\Database\DatabaseConfig;
use Ardesia\Database\Migrations\Migrator;
use Ardesia\Log\LogConfig;
use Ardesia\Log\Logger;
use Ardesia\Log\StreamHandler;
use Ardesia\Models\Model;

/**
 * The services every application has. Each one is built only if it is used, and
 * a configuration object in config/ replaces the one read from the environment.
 */
final readonly class CoreModule implements Module
{
    public function register(Container $container): void
    {
        $container->singleton(ExceptionHandler::class);
        $container->singleton(Logger::class, static function (Container $container): Logger {
            $config = $container->make(LogConfig::class);

            return new Logger(new StreamHandler($config->path), $config->level);
        });

        $container->singleton(DatabaseConfig::class, static fn (Container $container): DatabaseConfig => DatabaseConfig::fromEnv($container->make(Env::class)));
        $container->singleton(Database::class, static fn (Container $container): Database => new Database($container->make(DatabaseConfig::class)));
        Model::useDatabase(static fn (): Database => $container->make(Database::class));

        $container->bind(Migrator::class, static fn (Container $container): Migrator => new Migrator(
            $container->make(Database::class)->connection(),
            [$container->make(Paths::class)->to('database/migrations')],
        ));

        $container->singleton(ConsoleKernel::class, static function (Container $container): ConsoleKernel {
            $kernel = new ConsoleKernel($container, $container->make(ExceptionHandler::class));
            $kernel->add(
                Commands\About::class,
                Commands\GenerateKey::class,
                Commands\ListRoutes::class,
                Commands\Make::class,
                Commands\Migrate::class,
                Commands\MigrateRollback::class,
                Commands\MigrateStatus::class,
                Commands\Seed::class,
                Commands\Serve::class,
            );

            return $kernel;
        });
    }
}
