<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/**
 * What an array contains: ListOf('int'), ListOf(Size::class) for an enum, or
 * ListOf(OrderLine::class) for other Data.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class ListOf
{
    public function __construct(public string $type)
    {
    }
}
