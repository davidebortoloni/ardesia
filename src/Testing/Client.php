<?php

declare(strict_types=1);

namespace Ardesia\Testing;

use Ardesia\Auth\Auth;
use Ardesia\Auth\Authenticatable;
use Ardesia\Foundation\Application;
use Ardesia\Http\Headers;
use Ardesia\Http\Method;
use Ardesia\Http\Request;
use Ardesia\Models\Model;
use Ardesia\Session\Session;
use Ardesia\Session\SessionConfig;
use Ardesia\Session\SessionStore;

/**
 * Sends requests to the application as a browser does, without a server:
 * it keeps the cookies from one request to the next.
 */
final class Client
{
    /** @var array<string, string> */
    public private(set) array $cookies = [];

    /** @var array<string, string> */
    private array $headers = [];

    public function __construct(private readonly Application $app, private readonly string $origin = 'http://localhost')
    {
    }

    /** Send this header with every request from now on. */
    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function withCookie(string $name, string $value): self
    {
        $this->cookies[$name] = $value;

        return $this;
    }

    public function withToken(string $token): self
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    /** @param array<string, string> $headers */
    public function get(string $url, array $headers = []): TestResponse
    {
        return $this->send(Method::Get, $url, headers: $headers);
    }

    /**
     * Submit a form.
     *
     * @param array<array-key, mixed> $form
     * @param array<string, string> $headers
     */
    public function post(string $url, array $form = [], array $headers = []): TestResponse
    {
        return $this->send(Method::Post, $url, $form, $headers);
    }

    /**
     * Call an API: the data goes as JSON, and JSON is what comes back.
     *
     * @param array<array-key, mixed>|null $data
     * @param array<string, string> $headers
     */
    public function json(Method $method, string $url, ?array $data = null, array $headers = []): TestResponse
    {
        $headers += ['Accept' => 'application/json'] + ($data === null ? [] : ['Content-Type' => 'application/json']);

        return $this->send($method, $url, [], $headers, $data === null ? '' : json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<array-key, mixed> $form
     * @param array<string, string> $headers
     */
    public function send(Method $method, string $url, array $form = [], array $headers = [], string $body = ''): TestResponse
    {
        $parts = parse_url(str_starts_with($url, '/') ? $this->origin.$url : $url) ?: [];
        parse_str($parts['query'] ?? '', $query);
        $response = $this->app->handle(new Request(
            $method,
            $parts['path'] ?? '/',
            $query,
            $form,
            $this->cookies,
            headers: new Headers([...$this->headers, ...$headers]),
            body: $body,
            scheme: $parts['scheme'] ?? 'http',
            host: ($parts['host'] ?? 'localhost').(isset($parts['port']) ? ":{$parts['port']}" : ''),
        ));

        foreach ($response->headers->all()['set-cookie'] ?? [] as $cookie) {
            $this->keep($cookie);
        }

        return new TestResponse($response, $this->session());
    }

    /** Be this user from now on, without going through the login page. */
    public function login(Model&Authenticatable $user): self
    {
        $config = $this->app->container->make(SessionConfig::class);
        $session = $this->session();
        $scope = $this->app->container->scope();
        $scope->instance(Session::class, $session);
        $scope->make(Auth::class)->login($user);
        $session->save($this->app->container->make(SessionStore::class), $session->seconds($config->minutes * 60));
        $name = str_starts_with($this->origin, 'https://') && $config->domain === null ? "__Host-{$config->cookie}" : $config->cookie;

        return $this->withCookie($name, $session->id);
    }

    /** What the application remembers about this client. */
    public function session(): Session
    {
        $name = $this->app->container->make(SessionConfig::class)->cookie;

        return Session::start($this->app->container->make(SessionStore::class), $this->cookies["__Host-{$name}"] ?? $this->cookies[$name] ?? null);
    }

    private function keep(string $cookie): void
    {
        [$name, $value] = [...explode('=', strtok($cookie, ';') ?: '', 2), ''];

        if (str_contains($cookie, 'Max-Age=0')) {
            unset($this->cookies[$name]);
        } else {
            $this->cookies[$name] = rawurldecode($value);
        }
    }
}
