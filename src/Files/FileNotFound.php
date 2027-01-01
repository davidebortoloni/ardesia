<?php

declare(strict_types=1);

namespace Ardesia\Files;

use Ardesia\Http\HttpException;

/** Becomes a 404 when nobody catches it. */
final class FileNotFound extends HttpException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct(404, 'The file does not exist.');
    }
}
