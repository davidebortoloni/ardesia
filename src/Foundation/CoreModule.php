<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Ardesia\Cache\Cache;
use Ardesia\Cache\CacheConfig;
use Ardesia\Cache\CacheDriver;
use Ardesia\Cache\DatabaseStore;
use Ardesia\Cache\FileStore;
use Ardesia\Cache\MemoryStore;
use Ardesia\Cache\RedisStore;
use Ardesia\Cache\Store;
use Ardesia\Config\Env;
use Ardesia\Console\Commands;
use Ardesia\Console\Kernel as ConsoleKernel;
use Ardesia\Container\Container;
use Ardesia\Database\Database;
use Ardesia\Database\DatabaseConfig;
use Ardesia\Database\Migrations\Migrator;
use Ardesia\Events\Listeners;
use Ardesia\Files\Disk;
use Ardesia\Files\Files;
use Ardesia\Files\FilesConfig;
use Ardesia\Files\SendFile;
use Ardesia\HttpClient\CurlTransport;
use Ardesia\HttpClient\Transport;
use Ardesia\Log\LogConfig;
use Ardesia\Log\Logger;
use Ardesia\Log\StreamHandler;
use Ardesia\Mail\FileTransport;
use Ardesia\Mail\MailConfig;
use Ardesia\Mail\MailDriver;
use Ardesia\Mail\MemoryTransport;
use Ardesia\Mail\SmtpTransport;
use Ardesia\Mail\Transport as MailTransport;
use Ardesia\Models\Model;
use Ardesia\Queue\DatabaseStore as QueueDatabaseStore;
use Ardesia\Queue\MemoryStore as QueueMemoryStore;
use Ardesia\Queue\QueueConfig;
use Ardesia\Queue\QueueDriver;
use Ardesia\Queue\QueueStore;
use Ardesia\Queue\Worker;
use Ardesia\Routing\RequireSignature;
use Ardesia\Routing\RouteCollection;
use Ardesia\Routing\Router;
use Ardesia\Routing\UrlGenerator;
use Ardesia\Security\Encrypter;
use Ardesia\Session\DatabaseStore as SessionDatabaseStore;
use Ardesia\Session\FileStore as SessionFileStore;
use Ardesia\Session\MemoryStore as SessionMemoryStore;
use Ardesia\Session\SessionConfig;
use Ardesia\Session\SessionDriver;
use Ardesia\Session\SessionStore;
use Ardesia\Support\Translator;
use Ardesia\Validation\Messages;
use Ardesia\View\Assets;
use Ardesia\View\Templates;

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

        $container->singleton(Translator::class, static fn (Container $container): Translator => new Translator(
            $container->make(Paths::class)->to('lang'),
            $container->make(AppConfig::class)->locale,
        ));
        $container->singleton(Messages::class, static fn (Container $container): Messages => new Messages($container->make(Translator::class)));
        $container->singleton(Encrypter::class, static fn (Container $container): Encrypter => new Encrypter($container->make(AppConfig::class)->key));

        $this->cache($container);
        $this->sessions($container);
        $this->queues($container);
        $this->files($container);
        $this->mail($container);
        $this->views($container);

        $container->singleton(DatabaseConfig::class, static fn (Container $container): DatabaseConfig => DatabaseConfig::fromEnv($container->make(Env::class), $container->make(Paths::class)->base));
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
                Commands\CompileViews::class,
                Commands\GenerateKey::class,
                Commands\LinkFiles::class,
                Commands\ListRoutes::class,
                Commands\Make::class,
                Commands\Migrate::class,
                Commands\MigrateRollback::class,
                Commands\MigrateStatus::class,
                Commands\QueueFailed::class,
                Commands\QueueForget::class,
                Commands\QueueRestart::class,
                Commands\QueueRetry::class,
                Commands\QueueWork::class,
                Commands\ScheduleList::class,
                Commands\ScheduleRun::class,
                Commands\ScheduleWork::class,
                Commands\Seed::class,
                Commands\Serve::class,
            );

            return $kernel;
        });
    }

    private function cache(Container $container): void
    {
        $container->singleton(CacheConfig::class, static fn (Container $container): CacheConfig => CacheConfig::fromEnv($container->make(Env::class)));
        $container->singleton(Store::class, static function (Container $container): Store {
            $config = $container->make(CacheConfig::class);

            return match ($config->driver) {
                CacheDriver::File => new FileStore($container->make(Paths::class)->storage('cache')),
                CacheDriver::Database => new DatabaseStore($container->make(Database::class)),
                CacheDriver::Memory => new MemoryStore(),
                CacheDriver::Redis => RedisStore::connect($config),
            };
        });
        $container->singleton(Cache::class);
    }

    private function sessions(Container $container): void
    {
        $container->singleton(SessionConfig::class, static fn (Container $container): SessionConfig => SessionConfig::fromEnv($container->make(Env::class)));
        $container->singleton(SessionStore::class, static fn (Container $container): SessionStore => match ($container->make(SessionConfig::class)->driver) {
            SessionDriver::File => new SessionFileStore($container->make(Paths::class)->storage('sessions')),
            SessionDriver::Database => new SessionDatabaseStore($container->make(Database::class)),
            SessionDriver::Memory => new SessionMemoryStore(),
        });
    }

    private function queues(Container $container): void
    {
        $container->singleton(Listeners::class);
        $container->singleton(Worker::class);
        $container->singleton(QueueConfig::class, static fn (Container $container): QueueConfig => QueueConfig::fromEnv($container->make(Env::class)));
        $container->singleton(QueueStore::class, static fn (Container $container): QueueStore => match ($container->make(QueueConfig::class)->driver) {
            QueueDriver::Memory => new QueueMemoryStore(),
            default => new QueueDatabaseStore($container->make(Database::class)),
        });
    }

    private function files(Container $container): void
    {
        $container->singleton(Transport::class, CurlTransport::class);
        $container->singleton(FilesConfig::class, static fn (): FilesConfig => new FilesConfig());
        $container->singleton(Files::class);
        $container->bind(Disk::class, static fn (Container $container): Disk => $container->make(Files::class)->disk());
        new Router($container->make(RouteCollection::class))
            ->get('/temporary-files/{disk}/{path*}', SendFile::class)
            ->middleware(RequireSignature::class)
            ->name(Files::ROUTE);
    }

    private function views(Container $container): void
    {
        $container->singleton(Templates::class, static fn (Container $container): Templates => new Templates(
            [$container->make(Paths::class)->to('views'), dirname(__DIR__, 2).'/views'],
            $container->make(Paths::class)->storage('views'),
            $container->make(AppConfig::class)->debug,
        ));
        $container->singleton(Assets::class, static fn (Container $container): Assets => new Assets(
            $container->make(Paths::class),
            $container->make(UrlGenerator::class),
            $container->make(AppConfig::class)->debug,
        ));
    }

    private function mail(Container $container): void
    {
        $container->singleton(MailConfig::class, static fn (Container $container): MailConfig => MailConfig::fromEnv($container->make(Env::class)));
        $container->singleton(MailTransport::class, static fn (Container $container): MailTransport => match ($container->make(MailConfig::class)->driver) {
            MailDriver::Smtp => new SmtpTransport($container->make(MailConfig::class)),
            MailDriver::File => new FileTransport($container->make(Paths::class)->storage('mail')),
            MailDriver::Memory => new MemoryTransport(),
        });
    }
}
