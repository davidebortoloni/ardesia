<?php

declare(strict_types=1);

namespace Ardesia\Security;

use Ardesia\Http\HttpException;
use Ardesia\Http\Method;
use Ardesia\Http\Middleware\Middleware;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Closure;

/**
 * Stops other sites from sending forms in the name of a logged in visitor.
 *
 * Every current browser says where a request comes from, in headers that a page
 * cannot change. Nothing has to be added to the forms. A request without those
 * headers does not come from a browser, so it has no cookies to abuse.
 */
final readonly class PreventForgery implements Middleware
{
    /** @param list<string> $trusted other origins that may send requests, as https://pay.example.com */
    public function __construct(private array $trusted = [])
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method, [Method::Get, Method::Head, Method::Options], true) && ! $this->isAllowed($request)) {
            throw new HttpException(403, 'This request comes from another site.');
        }

        return $next($request);
    }

    private function isAllowed(Request $request): bool
    {
        $origin = $request->headers->get('Origin');

        if ($origin !== null && in_array($origin, $this->trusted, true)) {
            return true;
        }

        $site = $request->headers->get('Sec-Fetch-Site');

        if ($site !== null) {
            return in_array($site, ['same-origin', 'none'], true);
        }

        return $origin === null || $origin === $request->origin();
    }
}
