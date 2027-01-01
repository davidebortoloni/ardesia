<?php

declare(strict_types=1);

namespace Ardesia\HttpClient;

use Ardesia\Http\Headers;
use Ardesia\Http\Method;

/** A request to another server, ready to leave. */
final readonly class OutgoingRequest
{
    /** @param string|resource $body a resource is sent piece by piece */
    public function __construct(
        public Method $method,
        public string $url,
        public Headers $headers = new Headers(),
        public mixed $body = '',
        public float $timeout = 30,
        public float $connectTimeout = 5,
        /** Where to write the response instead of keeping it in memory. */
        public ?string $saveTo = null,
    ) {
    }

    /** @param string|resource $body */
    public function withBody(mixed $body, string $contentType): self
    {
        return clone($this, ['body' => $body, 'headers' => new Headers([...$this->headers->all(), 'content-type' => $contentType])]);
    }

    public function savedTo(string $path): self
    {
        return clone($this, ['saveTo' => $path]);
    }
}
