<?php

declare(strict_types=1);

namespace Ardesia\Console;

use ReflectionClass;
use ReflectionMethod;

/** What can be typed after the name of a command. */
final readonly class Signature
{
    /**
     * @param class-string $class
     * @param array<string, Parameter> $parameters by name in PHP
     */
    private function __construct(public string $class, public Command $command, public array $parameters)
    {
    }

    /** @param class-string $class */
    public static function of(string $class): self
    {
        $attribute = new ReflectionClass($class)->getAttributes(Command::class)[0] ?? throw new \LogicException("[{$class}] needs the Command attribute.");

        if (! method_exists($class, '__invoke')) {
            throw new \LogicException("The command [{$class}] needs an __invoke() method.");
        }

        $parameters = [];

        foreach (new ReflectionMethod($class, '__invoke')->getParameters() as $parameter) {
            $described = Parameter::from($parameter);

            if ($described !== null) {
                $parameters[$parameter->getName()] = $described;
            }
        }

        return new self($class, $attribute->newInstance(), $parameters);
    }

    /**
     * @param list<string> $line what follows the name of the command
     *
     * @return array<string, mixed> values by parameter name; the variadic one is a list
     */
    public function parse(array $line): array
    {
        $values = $arguments = [];
        $onlyArguments = false;

        while ($line !== []) {
            $word = array_shift($line);

            if ($word === '--' && ! $onlyArguments) {
                $onlyArguments = true;
            } elseif ($onlyArguments || ! str_starts_with($word, '-') || $word === '-') {
                $arguments[] = $word;
            } else {
                $parts = explode('=', $word, 2);
                [$word, $value] = [$parts[0], $parts[1] ?? null];
                [$name, $option] = $this->option($word);

                if ($option->isFlag()) {
                    $values[$name] = $value === null ? ! str_starts_with($word, '--no-') : $option->convert($value);
                } else {
                    $values[$name] = $option->convert($value ?? array_shift($line) ?? throw new ConsoleException("The option {$word} needs a value."));
                }
            }
        }

        foreach ($this->parameters as $name => $parameter) {
            if ($parameter->isOption) {
                if ($parameter->isFlag() && ! $parameter->dependency->hasDefault) {
                    $values[$name] ??= false;
                }
            } elseif ($parameter->dependency->variadic) {
                $values[$name] = array_map($parameter->convert(...), $arguments);
                $arguments = [];
            } elseif ($arguments !== []) {
                $values[$name] = $parameter->convert(array_shift($arguments));
            }

            if ($parameter->isRequired() && ! array_key_exists($name, $values)) {
                throw new ConsoleException("The {$parameter->name} is missing. Usage: {$this->usage()}");
            }
        }

        return $arguments === [] ? $values : throw new ConsoleException("Too many arguments: {$arguments[0]}. Usage: {$this->usage()}");
    }

    public function usage(): string
    {
        $arguments = array_filter($this->parameters, static fn (Parameter $parameter): bool => ! $parameter->isOption);

        return implode(' ', [$this->command->name, ...array_map(static fn (Parameter $parameter): string => $parameter->usage(), array_values($arguments))]);
    }

    /** @return array{string, Parameter} */
    private function option(string $word): array
    {
        foreach ($this->parameters as $name => $parameter) {
            if ($parameter->isOption && in_array($word, ["--{$parameter->name}", $parameter->short === null ? null : "-{$parameter->short}", $parameter->isFlag() ? "--no-{$parameter->name}" : null], true)) {
                return [$name, $parameter];
            }
        }

        throw new ConsoleException("The command {$this->command->name} has no option {$word}.");
    }
}
