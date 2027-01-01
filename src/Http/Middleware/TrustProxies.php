<?php

declare(strict_types=1);

namespace Ardesia\Http\Middleware;

use Ardesia\Http\HttpException;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Closure;

/**
 * Believes the X-Forwarded headers only when they come from a known proxy, and
 * answers only to known hosts when a list is given.
 */
final readonly class TrustProxies implements Middleware
{
    /**
     * @param list<string> $proxies addresses or ranges, such as 10.0.0.0/8
     * @param list<string> $hosts
     */
    public function __construct(private array $proxies = [], private array $hosts = [])
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isProxy($request->ip)) {
            $request = $request->withClient(
                scheme: $this->first($request, 'X-Forwarded-Proto') === 'https' ? 'https' : $request->scheme,
                host: $this->first($request, 'X-Forwarded-Host') ?? $request->host,
                ip: $this->client($request),
            );
        }

        $host = strtolower((string) preg_replace('/:\d+$/', '', $request->host));

        if ($this->hosts !== [] && ! in_array($host, $this->hosts, true)) {
            throw new HttpException(400, 'This host is not served here.');
        }

        return $next($request);
    }

    /** The nearest address that is not one of our proxies: earlier ones can be forged. */
    private function client(Request $request): string
    {
        $chain = array_reverse(array_map(trim(...), explode(',', $request->headers->get('X-Forwarded-For') ?? '')));

        return array_find($chain, fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false && ! $this->isProxy($ip)) ?? $request->ip;
    }

    private function first(Request $request, string $header): ?string
    {
        $value = trim(explode(',', $request->headers->get($header) ?? '')[0]);

        return $value === '' ? null : $value;
    }

    private function isProxy(string $ip): bool
    {
        return array_any($this->proxies, static fn (string $range): bool => self::contains($range, $ip));
    }

    private static function contains(string $range, string $ip): bool
    {
        $parts = explode('/', $range, 2);
        $network = inet_pton($parts[0]);
        $address = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : inet_pton($ip);

        if ($network === false || $address === false || strlen($network) !== strlen($address)) {
            return false;
        }

        $bits = isset($parts[1]) ? (int) $parts[1] : strlen($network) * 8;
        $mask = str_pad(str_repeat("\xff", intdiv($bits, 8)).($bits % 8 === 0 ? '' : chr(0xFF << (8 - $bits % 8) & 0xFF)), strlen($network), "\0");

        return ($network & $mask) === ($address & $mask);
    }
}
