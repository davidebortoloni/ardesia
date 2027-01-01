<?php

declare(strict_types=1);

namespace Ardesia\Auth;

use Attribute;

/** The class that says who can do what with a model. Written on the model. */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Policy
{
    /** @param class-string $class */
    public function __construct(public string $class)
    {
    }
}
