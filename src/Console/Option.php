<?php

declare(strict_types=1);

namespace Ardesia\Console;

use Attribute;

/** A parameter written as --name=value, or just --name when it is a bool. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Option
{
    public function __construct(public string $description = '', public ?string $short = null)
    {
    }
}
