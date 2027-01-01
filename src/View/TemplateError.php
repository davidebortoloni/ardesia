<?php

declare(strict_types=1);

namespace Ardesia\View;

use LogicException;
use Throwable;

/** A mistake in a template. It points at the line of the template, not at the compiled file. */
final class TemplateError extends LogicException
{
    public function __construct(string $message, ?string $file = null, ?int $line = null, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);

        if ($file !== null) {
            $this->file = $file;
            $this->line = $line ?? 1;
        }
    }
}
