<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Container\Container;

/** What a rule can look at besides its own value. */
final readonly class Context
{
    /** @param array<array-key, mixed> $input everything the client sent next to this value */
    public function __construct(public string $field, public array $input, public Container $container)
    {
    }
}
