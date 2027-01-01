<?php

declare(strict_types=1);

namespace Ardesia\Validation;

/**
 * Why a value is refused: the name of a message, and what to write in it.
 */
final readonly class Failure
{
    /** @param array<string, scalar> $values */
    public function __construct(public string $message, public array $values = [])
    {
    }
}
