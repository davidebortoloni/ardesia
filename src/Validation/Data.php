<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Container\Container;
use Ardesia\Http\FromRequest;
use Ardesia\Http\Request;

/**
 * Typed and validated input. The constructor says what is expected: types,
 * nullable or default values for what can be missing, attributes for the rest.
 * A controller that asks for the class receives a valid object, or never runs.
 */
abstract readonly class Data implements FromRequest
{
    public static function fromRequest(Request $request, Container $container): static
    {
        return static::from([...$request->query->all(), ...$request->input->all(), ...$request->files->all()], $container);
    }

    /** @param array<array-key, mixed> $input */
    public static function from(array $input, Container $container): static
    {
        return $container->make(Validator::class)->validate(static::class, $input, $container);
    }

    /** @return array<string, mixed> by property name, ready for Model::create(...$data->toArray()) */
    public function toArray(): array
    {
        /** @var array<string, mixed> */
        return get_object_vars($this);
    }
}
