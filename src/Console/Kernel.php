<?php

declare(strict_types=1);

namespace Ardesia\Console;

use Ardesia\Container\Container;
use Ardesia\Foundation\ExceptionHandler;
use Ardesia\Foundation\Version;
use Throwable;

/**
 * Finds and runs the commands of the application.
 */
final class Kernel
{
    /** @var array<string, class-string> */
    private array $commands = [];

    public function __construct(private readonly Container $container, private readonly ExceptionHandler $exceptions)
    {
    }

    /** @param class-string ...$commands */
    public function add(string ...$commands): void
    {
        foreach ($commands as $command) {
            $this->commands[Signature::of($command)->command->name] = $command;
        }
    }

    /**
     * @param list<string> $arguments the command line, without the name of the script
     *
     * @return int 0 when everything went well
     */
    public function run(array $arguments, Output $output = new Output()): int
    {
        $name = array_shift($arguments) ?? 'list';

        // "help migrate" is another way to write "migrate --help".
        if ($name === 'help' && $arguments !== []) {
            [$name, $arguments] = [$arguments[0], ['--help']];
        }

        if (in_array($name, ['list', 'help', '--help', '-h'], true)) {
            $this->list($output);

            return 0;
        }

        if (in_array($name, ['--version', '-V'], true)) {
            $output->line('Ardesia '.Version::CURRENT);

            return 0;
        }

        // make:model Post is the command "make" with "model" as its first argument.
        if (! isset($this->commands[$name]) && str_contains($name, ':')) {
            [$group, $argument] = explode(':', $name, 2);

            if (isset($this->commands[$group])) {
                [$name, $arguments] = [$group, [$argument, ...$arguments]];
            }
        }

        if (! isset($this->commands[$name])) {
            $output->error("There is no command called {$name}.".$this->suggestion($name));

            return 1;
        }

        $signature = Signature::of($this->commands[$name]);

        if (array_intersect($arguments, ['--help', '-h']) !== []) {
            $this->help($signature, $output);

            return 0;
        }

        try {
            return $this->call($signature, $signature->parse($arguments), $output);
        } catch (ConsoleException $exception) {
            $output->error($exception->getMessage());

            return 1;
        } catch (Throwable $exception) {
            $this->exceptions->report($exception);
            $output->error($exception::class.': '.$exception->getMessage());
            $output->line($output->color('gray', "{$exception->getFile()}:{$exception->getLine()}"));

            return 1;
        } finally {
            $this->container->reset();
        }
    }

    /** @return array<string, class-string> */
    public function commands(): array
    {
        ksort($this->commands);

        return $this->commands;
    }

    /** @param array<string, mixed> $values */
    private function call(Signature $signature, array $values, Output $output): int
    {
        $scope = $this->container->scope();
        $scope->instance(Output::class, $output);
        $command = $scope->make($signature->class);
        $rest = [];

        foreach ($signature->parameters as $name => $parameter) {
            if ($parameter->dependency->variadic && is_array($values[$name])) {
                $rest = $values[$name];
                unset($values[$name]);
            }
        }

        if (! is_callable($command)) {
            throw new \LogicException("The command [{$signature->class}] needs an __invoke() method.");
        }

        $result = $scope->call($command, $values, ...array_values($rest));

        return is_int($result) ? $result : 0;
    }

    private function list(Output $output): void
    {
        $output->line($output->color('bold', 'Ardesia'));
        $output->line();
        $group = '';

        foreach ($this->commands() as $name => $class) {
            $current = str_contains($name, ':') ? (string) strstr($name, ':', true) : '';

            if ($current !== $group) {
                $output->line();
                $group = $current;
            }

            $output->line('  '.$output->color('green', str_pad($name, 20)).Signature::of($class)->command->description);
        }
    }

    private function help(Signature $signature, Output $output): void
    {
        $output->line($signature->command->description);
        $output->line();
        $output->line('  '.$output->color('green', $signature->usage()));
        $output->line();

        foreach ($signature->parameters as $parameter) {
            $output->line('  '.str_pad($parameter->usage(), 24).$parameter->description);
        }
    }

    private function suggestion(string $name): string
    {
        $near = array_filter(array_keys($this->commands), static fn (string $command): bool => levenshtein($name, $command) <= 3 || str_contains($command, $name));

        return $near === [] ? '' : ' Did you mean '.implode(' or ', array_slice($near, 0, 3)).'?';
    }
}
