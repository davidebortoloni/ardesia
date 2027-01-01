<?php

declare(strict_types=1);

namespace Ardesia\Http;

enum Method: string
{
    case Get = 'GET';
    case Head = 'HEAD';
    case Post = 'POST';
    case Put = 'PUT';
    case Patch = 'PATCH';
    case Delete = 'DELETE';
    case Options = 'OPTIONS';

    /** Safe methods never change state, so they need no CSRF token. */
    public function isSafe(): bool
    {
        return match ($this) {
            self::Get, self::Head, self::Options => true,
            default => false,
        };
    }
}
