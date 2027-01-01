<?php

declare(strict_types=1);

namespace Ardesia\Http;

use Closure;

final class Response
{
    private const array REASONS = [
        200 => 'OK', 201 => 'Created', 202 => 'Accepted', 204 => 'No Content', 206 => 'Partial Content',
        301 => 'Moved Permanently', 302 => 'Found', 303 => 'See Other', 304 => 'Not Modified',
        307 => 'Temporary Redirect', 308 => 'Permanent Redirect',
        400 => 'Bad Request', 401 => 'Unauthorized', 402 => 'Payment Required', 403 => 'Forbidden', 404 => 'Not Found',
        405 => 'Method Not Allowed', 406 => 'Not Acceptable', 408 => 'Request Timeout', 409 => 'Conflict', 410 => 'Gone',
        413 => 'Content Too Large', 415 => 'Unsupported Media Type', 419 => 'Page Expired', 422 => 'Unprocessable Content',
        429 => 'Too Many Requests', 500 => 'Internal Server Error', 502 => 'Bad Gateway', 503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
    ];

    public readonly Headers $headers;

    /** @param array<string, string|list<string>> $headers */
    public function __construct(
        public readonly string $body = '',
        public readonly int $status = 200,
        array $headers = [],
        /** Writes the body piece by piece instead of holding it in memory. */
        public readonly ?Closure $stream = null,
    ) {
        $this->headers = new Headers($headers);
    }

    /** @param array<string, string|list<string>> $headers */
    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        return new self($json, $status, ['Content-Type' => 'application/json', ...$headers]);
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self($text, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public static function noContent(): self
    {
        return new self(status: 204);
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self(status: $status, headers: ['Location' => $url]);
    }

    /** @param Closure(): void $write */
    public static function stream(Closure $write, string $contentType = 'application/octet-stream'): self
    {
        return new self(headers: ['Content-Type' => $contentType], stream: $write);
    }

    public static function download(string $path, string $name): self
    {
        $ascii = (string) preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);

        return new self(headers: [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) filesize($path),
            'Content-Disposition' => "attachment; filename=\"{$ascii}\"; filename*=UTF-8''".rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
        ], stream: static function () use ($path): void {
            readfile($path);
        });
    }

    public static function reason(int $status): string
    {
        return self::REASONS[$status] ?? 'Error';
    }

    public function withCookie(Cookie $cookie): self
    {
        $this->headers->add('Set-Cookie', $cookie->toHeader());

        return $this;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers->set($name, $value);

        return $this;
    }

    /** The same answer without its body, for HEAD requests. */
    public function withoutBody(): self
    {
        return clone($this, ['body' => '', 'stream' => null]);
    }
}
