<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Argument;
use Ardesia\Console\Command;
use Ardesia\Console\ConsoleException;
use Ardesia\Console\Option;
use Ardesia\Console\Output;
use Ardesia\Container\Container;
use Ardesia\Database\Seeder;
use Ardesia\Foundation\AppConfig;
use Ardesia\Foundation\Environment;

#[Command('db:seed', 'Fill the database with data to start from')]
final readonly class Seed
{
    public function __invoke(
        Container $container,
        Output $output,
        AppConfig $config,
        #[Argument('The seeder class')] string $class = Seeder::DEFAULT,
        #[Option('Do not ask for confirmation in production')] bool $force = false,
    ): void {
        if ($config->environment === Environment::Production && ! $force && ! $output->confirm('This is the production database. Continue?')) {
            throw new ConsoleException('Nothing was changed. In a script, use --force.');
        }

        self::run($container, $output, $class);
    }

    public static function run(Container $container, Output $output, string $class): void
    {
        if (! is_a($class, Seeder::class, true)) {
            throw new ConsoleException("The class {$class} is not a seeder.");
        }

        $container->make($class)->run();
        $output->success("{$class} has run.");
    }
}
