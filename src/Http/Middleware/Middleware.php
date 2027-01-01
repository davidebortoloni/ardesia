<?php

declare(strict_types=1);

namespace Ardesia\Http\Middleware;

use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Closure;

interface Middleware
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response;
}
