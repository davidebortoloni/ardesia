<?php

declare(strict_types=1);

namespace Ardesia\Auth;

use Ardesia\Container\Container;
use Ardesia\Http\HttpException;
use Ardesia\Http\Method;
use Ardesia\Http\Middleware\Middleware;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Ardesia\Session\Session;
use Closure;

/** Lets through only who is logged in, with a session or with a token. */
final readonly class Authenticate implements Middleware
{
    public const string INTENDED = '_intended';

    public function __construct(private Auth $auth, private Tokens $tokens, private AuthConfig $config, private Container $scope)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if ($token !== null) {
            $this->auth->use($this->tokens->user($token) ?? throw new HttpException(401, 'The token is not valid.', ['WWW-Authenticate' => 'Bearer']));
        }

        if ($this->auth->check()) {
            return $next($request);
        }

        if ($request->wantsJson() || $request->isJson() || ! $this->scope->has(Session::class)) {
            throw new HttpException(401, 'You have to log in first.');
        }

        // Only an address of ours, and only one that can be opened again.
        if ($request->method === Method::Get) {
            $this->scope->make(Session::class)->put(self::INTENDED, $request->path);
        }

        return Response::redirect($this->config->loginPath);
    }
}
