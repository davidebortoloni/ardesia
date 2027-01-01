<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use Ardesia\Http\HttpException;
use Ardesia\Http\Middleware\Middleware;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Closure;

/** Lets through only addresses made by SignedUrls, unchanged and not expired. */
final readonly class RequireSignature implements Middleware
{
    public function __construct(private SignedUrls $urls)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        return $this->urls->isValid($request) ? $next($request) : throw HttpException::forbidden('This link is not valid, or has expired.');
    }
}
