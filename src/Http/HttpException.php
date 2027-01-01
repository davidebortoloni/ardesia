<?php

declare(strict_types=1);

namespace Ardesia\Http;

use RuntimeException;
use Throwable;

/**
 * Throw it anywhere to answer with that status.
 */
class HttpException extends RuntimeException
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        string $message = '',
        public readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message !== '' ? $message : Response::reason($status), 0, $previous);
    }

    public static function notFound(string $message = ''): self
    {
        return new self(404, $message);
    }

    public static function forbidden(string $message = ''): self
    {
        return new self(403, $message);
    }

    /** @param list<string> $allowed */
    public static function methodNotAllowed(array $allowed): self
    {
        return new self(405, headers: ['Allow' => implode(', ', $allowed)]);
    }
}
