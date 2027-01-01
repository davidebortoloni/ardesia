<?php

declare(strict_types=1);

namespace Ardesia\Console;

use Ardesia\Container\Dependency;
use Ardesia\Support\Str;
use BackedEnum;
use ReflectionNamedType;
use ReflectionParameter;

/** One argument or option of a command, read from its signature. */
final readonly class Parameter
{
    private function __construct(
        public Dependency $dependency,
        public string $name,
        public string $type,
        public string $description,
        public bool $isOption,
        public ?string $short,
    ) {
    }

    /** Null when the parameter is a service for the container. */
    public static function from(ReflectionParameter $parameter): ?self
    {
        $type = $parameter->getType();
        $name = $type instanceof ReflectionNamedType ? $type->getName() : 'string';

        if (! in_array($name, ['string', 'int', 'float', 'bool'], true) && ! is_a($name, BackedEnum::class, true)) {
            return null;
        }

        $option = ($parameter->getAttributes(Option::class)[0] ?? null)?->newInstance();
        $argument = ($parameter->getAttributes(Argument::class)[0] ?? null)?->newInstance();

        return new self(
            Dependency::from($parameter),
            $option === null ? $parameter->getName() : Str::kebab($parameter->getName()),
            $name,
            $option->description ?? $argument->description ?? '',
            $option !== null,
            $option?->short,
        );
    }

    public function isFlag(): bool
    {
        return $this->isOption && $this->type === 'bool';
    }

    public function isRequired(): bool
    {
        return ! $this->dependency->hasDefault && ! $this->dependency->nullable && ! $this->dependency->variadic && ! $this->isFlag();
    }

    public function convert(string $value): string|int|float|bool|BackedEnum
    {
        $converted = match ($this->type) {
            'string' => $value,
            'int' => filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
            'float' => filter_var($value, FILTER_VALIDATE_FLOAT, FILTER_NULL_ON_FAILURE),
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            default => $this->enumCase($value),
        };

        return $converted ?? throw new ConsoleException("[{$value}] is not a valid {$this->name}: ".$this->expected().'.');
    }

    public function usage(): string
    {
        if ($this->isOption) {
            return ($this->short === null ? '' : "-{$this->short}, ")."--{$this->name}".($this->isFlag() ? '' : '=…');
        }

        $name = $this->name.($this->dependency->variadic ? '…' : '');

        return $this->isRequired() ? "<{$name}>" : "[{$name}]";
    }

    private function enumCase(string $value): ?BackedEnum
    {
        /** @var class-string<BackedEnum> $enum */
        $enum = $this->type;

        return array_find($enum::cases(), static fn (BackedEnum $case): bool => (string) $case->value === $value);
    }

    private function expected(): string
    {
        return match ($this->type) {
            'int' => 'a whole number is expected',
            'float' => 'a number is expected',
            'bool' => 'true or false is expected',
            default => is_a($this->type, BackedEnum::class, true) ? 'choose one of '.implode(', ', array_map(strval(...), array_column($this->type::cases(), 'value'))) : 'text is expected',
        };
    }
}
