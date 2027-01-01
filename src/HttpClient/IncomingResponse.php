<?php

declare(strict_types=1);

namespace Ardesia\HttpClient;

use Ardesia\Http\Headers;
use Ardesia\Http\Input;

/** What the other server answered. */
final readonly class IncomingResponse
{
    public function __construct(public int $status, public string $body = '', public Headers $headers = new Headers())
    {
    }

    public function isOk(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /** The decoded body, or one value inside of it: json('data.0.name'). Null if it is not JSON. */
    public function json(?string $path = null, mixed $default = null): mixed
    {
        $data = json_decode($this->body, true);

        return $path === null ? $data ?? $default : new Input(is_array($data) ? $data : [])->get($path, $default);
    }

    public function header(string $name): ?string
    {
        return $this->headers->get($name);
    }

    /** @throws HttpClientException when the status is 400 or more */
    public function throw(): self
    {
        return $this->status < 400 ? $this : throw new HttpClientException("The server answered {$this->status}: ".mb_strcut($this->body, 0, 300), $this);
    }
}
