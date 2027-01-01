<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use Ardesia\Http\Request;
use Ardesia\Security\Encrypter;
use Ardesia\Support\Clock;

/** Addresses that cannot be changed, to confirm an email or share a file. */
final readonly class SignedUrls
{
    public function __construct(private UrlGenerator $urls, private Encrypter $encrypter)
    {
    }

    /** @param array<string, string|int|float> $parameters */
    public function route(string $name, array $parameters = [], ?int $seconds = null): string
    {
        $url = $this->urls->route($name, $seconds === null ? $parameters : [...$parameters, 'expires' => Clock::timestamp() + $seconds]);
        $path = substr($url, strlen($this->urls->to('/')) - 1);

        return $url.(str_contains($url, '?') ? '&' : '?').'signature='.$this->encrypter->sign($path);
    }

    public function isValid(Request $request): bool
    {
        $query = $request->query->all();
        $signature = $request->query->string('signature', '');
        $expires = $request->query->int('expires');
        unset($query['signature']);
        $path = $request->path.($query === [] ? '' : '?'.http_build_query($query, encoding_type: PHP_QUERY_RFC3986));

        return $this->encrypter->isSigned($path, $signature) && ($expires === null || $expires > Clock::timestamp());
    }
}
