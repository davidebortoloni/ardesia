<?php

declare(strict_types=1);

namespace Ardesia\Http;

use JsonException;

/**
 * One HTTP request. Immutable: middleware that changes it passes on a copy.
 */
final class Request
{
    public readonly Input $query;

    public readonly Input $cookies;

    public readonly Input $files;

    private ?Input $parsedBody = null;

    /**
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $form
     * @param array<array-key, mixed> $cookies
     * @param array<array-key, mixed> $files
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public readonly Method $method,
        public readonly string $path,
        array $query = [],
        private readonly array $form = [],
        array $cookies = [],
        array $files = [],
        public readonly Headers $headers = new Headers(),
        public readonly string $body = '',
        public readonly string $scheme = 'http',
        public readonly string $host = 'localhost',
        public readonly string $ip = '127.0.0.1',
        private readonly array $attributes = [],
    ) {
        $this->query = new Input($query);
        $this->cookies = new Input($cookies);
        $this->files = new Input($files);
    }

    /** The JSON body or the submitted form, whichever the client sent. */
    public Input $input {
        get => $this->parsedBody ??= new Input($this->isJson() ? $this->decodeJson() : $this->form);
    }

    public function isJson(): bool
    {
        return preg_match('#^application/(?:[\w.-]+\+)?json\b#i', $this->headers->get('Content-Type') ?? '') === 1;
    }

    public function wantsJson(): bool
    {
        $accept = strtok($this->headers->get('Accept') ?? '', ',;');

        return $accept !== false && preg_match('#[/+]json$#i', trim($accept)) === 1;
    }

    public function bearerToken(): ?string
    {
        return preg_match('/^Bearer\s+(\S+)$/i', $this->headers->get('Authorization') ?? '', $match) === 1 ? $match[1] : null;
    }

    public function isSecure(): bool
    {
        return $this->scheme === 'https';
    }

    public function file(string $key): ?UploadedFile
    {
        $file = $this->files->get($key);

        return $file instanceof UploadedFile ? $file : null;
    }

    /** Scheme and host, without a trailing slash. */
    public function origin(): string
    {
        return "{$this->scheme}://{$this->host}";
    }

    /** The full address without the query string. */
    public function url(): string
    {
        return $this->origin().$this->path;
    }

    public function attribute(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    public function withAttribute(string $name, mixed $value): self
    {
        return clone($this, ['attributes' => [...$this->attributes, $name => $value]]);
    }

    public function withClient(string $scheme, string $host, string $ip): self
    {
        return clone($this, ['scheme' => $scheme, 'host' => $host, 'ip' => $ip]);
    }

    public function withMethod(Method $method): self
    {
        return clone($this, ['method' => $method]);
    }

    /** @return array<array-key, mixed> */
    private function decodeJson(): array
    {
        if ($this->body === '') {
            return [];
        }

        try {
            $data = json_decode($this->body, true, 128, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'The request body is not valid JSON.');
        }

        return is_array($data) ? $data : [];
    }
}
