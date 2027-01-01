<?php

declare(strict_types=1);

namespace Ardesia\Console;

use Attribute;

/**
 * Makes a class a command. Its __invoke() runs it: the parameters are the
 * arguments and the options of the command line.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Command
{
    public function __construct(public string $name, public string $description = '')
    {
    }
}
