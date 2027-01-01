<?php

declare(strict_types=1);

namespace Ardesia\Session;

use Ardesia\Container\Container;
use Ardesia\Http\Cookie;
use Ardesia\Http\Middleware\Middleware;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Closure;

/**
 * Gives the request its session, and saves it after the response is ready.
 */
final readonly class StartSession implements Middleware
{
    public function __construct(private SessionStore $store, private SessionConfig $config, private Container $scope)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // The name prefix makes the browser refuse a cookie written by a subdomain or over http.
        $name = $request->isSecure() && $this->config->domain === null ? "__Host-{$this->config->cookie}" : $this->config->cookie;
        $session = Session::start($this->store, $request->cookies->string($name));
        $this->scope->instance(Session::class, $session);
        $response = $next($request->withAttribute(Session::class, $session));

        $seconds = $session->seconds($this->config->minutes * 60);

        if ($session->save($this->store, $seconds)) {
            $response->withCookie(new Cookie(
                $name,
                $session->id,
                $seconds,
                domain: $this->config->domain,
                secure: $request->isSecure(),
                sameSite: $this->config->sameSite,
            ));
        }

        return $response;
    }
}
