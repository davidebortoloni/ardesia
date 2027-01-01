<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Argument;
use Ardesia\Console\Command;
use Ardesia\Console\ConsoleException;
use Ardesia\Console\Option;
use Ardesia\Console\Output;
use Ardesia\Foundation\Paths;
use Ardesia\Support\Clock;
use Ardesia\Support\Str;
use Ardesia\View\Templates;

#[Command('make', 'Create a file: make:model Post, make:controller PostController…')]
final readonly class Make
{
    public function __construct(private Paths $paths, private Output $output)
    {
    }

    public function __invoke(
        #[Argument('What to create')] Template $type,
        #[Argument('The name, as in Post or Admin/PostController')] string $name,
        #[Option('Also create the migration of a model', short: 'm')] bool $migration = false,
    ): void {
        if ($type === Template::View || $type === Template::Component) {
            $this->view($type, $name);

            return;
        }

        if (preg_match('#^[A-Za-z_][A-Za-z0-9_/\\\\]*$#D', $name) !== 1) {
            throw new ConsoleException("[{$name}] cannot be the name of a class or a file.");
        }

        if ($type === Template::Migration) {
            $this->migration($name);

            return;
        }

        $parts = array_map(Str::studly(...), explode('/', str_replace('\\', '/', $name)));
        $class = (string) array_pop($parts);
        $folders = [...$type->folders(), ...$parts];
        $namespace = implode('\\', array_map(ucfirst(...), $folders));

        $this->write(implode('/', $folders)."/{$class}.php", $type->value, [
            'namespace' => $namespace,
            'class' => $class,
            'command' => Str::kebab($class),
            'text' => str_replace('_', ' ', Str::snake($class)),
        ]);

        if ($migration && $type === Template::Model) {
            $this->migration('create_'.Str::plural(Str::snake($class)).'_table');
        }
    }

    private function view(Template $type, string $name): void
    {
        $name = strtr($name, '.', '/');

        if (preg_match('#^[\w-]+(?:/[\w-]+)*$#D', $name) !== 1) {
            throw new ConsoleException("[{$name}] cannot be the name of a view: write it as posts.show.");
        }

        $this->write(implode('/', $type->folders())."/{$name}".Templates::EXTENSION, $type->value, ['text' => ucfirst(strtr(basename($name), '-_', '  '))]);
    }

    private function migration(string $name): void
    {
        $name = Str::snake($name);
        $table = preg_match('/^create_(\w+?)(?:_table)?$/', $name, $match) === 1 ? $match[1] : null;
        $change = preg_match('/_(?:to|from|in)_(\w+?)(?:_table)?$/', $name, $target) === 1 ? $target[1] : 'table_name';

        $this->write(
            'database/migrations/'.Clock::now()->format('Y_m_d_His')."_{$name}.php",
            $table === null ? 'migration.change' : 'migration.create',
            ['table' => $table ?? $change],
        );
    }

    /** @param array<string, string> $values */
    private function write(string $path, string $stub, array $values): void
    {
        $file = $this->paths->to($path);

        if (is_file($file)) {
            throw new ConsoleException("{$path} already exists.");
        }

        $content = (string) file_get_contents(__DIR__."/../../../stubs/make/{$stub}.stub");

        foreach ($values as $name => $value) {
            $content = str_replace("{{ {$name} }}", $value, $content);
        }

        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }

        file_put_contents($file, $content);
        $this->output->success("Created {$path}");
    }
}
