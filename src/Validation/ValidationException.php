<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Http\HttpException;

/**
 * The input is not valid. Answers 422 with the errors of each field.
 */
final class ValidationException extends HttpException
{
    /** @param non-empty-array<string, non-empty-list<string>> $errors by field, with dots for nested ones */
    public function __construct(public readonly array $errors)
    {
        $count = array_sum(array_map(count(...), $errors)) - 1;
        $first = array_first($errors)[0];

        parent::__construct(422, $count === 0 ? $first : "{$first} (and {$count} more)");
    }

    /** For a check that only the code can make, such as a wrong password. */
    public static function field(string $field, string $message): self
    {
        return new self([$field => [$message]]);
    }
}
