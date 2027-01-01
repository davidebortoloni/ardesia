<?php

declare(strict_types=1);

namespace Ardesia\Files;

use Ardesia\Support\Clock;

/** Signs requests the way Amazon calls "Signature Version 4". */
final readonly class S3Signature
{
    private const string UNSIGNED = 'UNSIGNED-PAYLOAD';

    public function __construct(private S3Config $config)
    {
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers
     * @param string|null $hash the SHA-256 of the body; null when it is not known before sending it
     *
     * @return array<string, string> all the headers to send
     */
    public function headers(string $method, string $url, array $query = [], array $headers = [], ?string $hash = null): array
    {
        $time = Clock::now()->setTimezone(Clock::utc())->format('Ymd\THis\Z');
        $headers = [
            ...array_change_key_case($headers),
            'host' => self::host($url),
            'x-amz-content-sha256' => $hash ?? self::UNSIGNED,
            'x-amz-date' => $time,
        ];
        ksort($headers);
        $signature = $this->sign($method, $url, $query, $headers, $hash ?? self::UNSIGNED, $time);
        $names = implode(';', array_keys($headers));

        return [...$headers, 'authorization' => "AWS4-HMAC-SHA256 Credential={$this->config->key}/{$this->scope($time)},SignedHeaders={$names},Signature={$signature}"];
    }

    /** An address that carries its own signature, valid for some seconds. */
    public function url(string $url, int $seconds): string
    {
        $time = Clock::now()->setTimezone(Clock::utc())->format('Ymd\THis\Z');
        $query = [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => "{$this->config->key}/{$this->scope($time)}",
            'X-Amz-Date' => $time,
            'X-Amz-Expires' => (string) $seconds,
            'X-Amz-SignedHeaders' => 'host',
        ];
        $signature = $this->sign('GET', $url, $query, ['host' => self::host($url)], self::UNSIGNED, $time);

        return "{$url}?".self::query($query)."&X-Amz-Signature={$signature}";
    }

    /** @param array<string, string> $query */
    public static function query(array $query): string
    {
        ksort($query);

        return http_build_query($query, encoding_type: PHP_QUERY_RFC3986);
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers sorted, with lowercase names
     */
    private function sign(string $method, string $url, array $query, array $headers, string $hash, string $time): string
    {
        $lines = array_map(static fn (string $name, string $value): string => "{$name}:".trim($value)."\n", array_keys($headers), $headers);
        $request = implode("\n", [$method, (string) (parse_url($url, PHP_URL_PATH) ?: '/'), self::query($query), implode('', $lines), implode(';', array_keys($headers)), $hash]);
        $text = implode("\n", ['AWS4-HMAC-SHA256', $time, $this->scope($time), hash('sha256', $request)]);
        $key = array_reduce(
            [substr($time, 0, 8), $this->config->region, 's3', 'aws4_request'],
            static fn (string $key, string $part): string => hash_hmac('sha256', $part, $key, true),
            "AWS4{$this->config->secret}",
        );

        return hash_hmac('sha256', $text, $key);
    }

    private function scope(string $time): string
    {
        return substr($time, 0, 8)."/{$this->config->region}/s3/aws4_request";
    }

    private static function host(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['host'] ?? '').(isset($parts['port']) ? ":{$parts['port']}" : '');
    }
}
