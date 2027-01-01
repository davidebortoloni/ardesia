<?php

declare(strict_types=1);

namespace Ardesia\Http;

use InvalidArgumentException;

/**
 * Safe by default: not readable by scripts, sent only over HTTPS, same site only.
 */
final readonly class Cookie
{
    public function __construct(
        public string $name,
        public string $value,
        /** Seconds to live; null lasts until the browser closes. */
        public ?int $maxAge = null,
        public string $path = '/',
        public ?string $domain = null,
        public bool $secure = true,
        public bool $httpOnly = true,
        public SameSite $sameSite = SameSite::Lax,
    ) {
        if ($name === '' || strpbrk($name, "=,; \t\r\n\v\f") !== false) {
            throw new InvalidArgumentException("[{$name}] is not a valid cookie name.");
        }
    }

    public static function forget(string $name, string $path = '/', ?string $domain = null): self
    {
        return new self($name, '', 0, $path, $domain);
    }

    public function toHeader(): string
    {
        return implode('; ', array_filter([
            $this->name.'='.rawurlencode($this->value),
            $this->maxAge === null ? null : "Max-Age={$this->maxAge}",
            "Path={$this->path}",
            $this->domain === null ? null : "Domain={$this->domain}",
            $this->secure ? 'Secure' : null,
            $this->httpOnly ? 'HttpOnly' : null,
            "SameSite={$this->sameSite->value}",
        ]));
    }
}
