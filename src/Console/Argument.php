<?php

declare(strict_types=1);

namespace Ardesia\Console;

use Attribute;

/** Describes an argument in the help of a command. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Argument
{
    public function __construct(public string $description = '')
    {
    }
}
