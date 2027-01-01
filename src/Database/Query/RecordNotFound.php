<?php

declare(strict_types=1);

namespace Ardesia\Database\Query;

use Ardesia\Http\HttpException;

final class RecordNotFound extends HttpException
{
    public function __construct(string $what)
    {
        parent::__construct(404, "{$what} not found.");
    }
}
