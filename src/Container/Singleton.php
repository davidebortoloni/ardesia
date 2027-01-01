<?php

declare(strict_types=1);

namespace Ardesia\Container;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Singleton
{
}
