<?php

declare(strict_types=1);

namespace Ardesia\HttpClient;

use Ardesia\Http\Headers;
use Ardesia\Http\Method;
use SensitiveParameter;

/**
 * Talks to other servers. Every setting returns a new client, so a client for
 * one service can be prepared once and kept.
 */
final readonly class HttpClient
{
    /** @param array<string, string> $headers */
    public function __construct(
        private Transport $transport = new CurlTransport(),
        private string $baseUrl = '',
        private array $headers = [],
        private float $timeout = 30,
        private int $tries = 1,
        private int $pause = 200,
    ) {
    }

    public function baseUrl(string $url): self
    {
        return clone($this, ['baseUrl' => rtrim($url, '/')]);
    }

    /** @param array<string, string> $headers */
    public function withHeaders(array $headers): self
    {
        return clone($this, ['headers' => [...$this->headers, ...$headers]]);
    }

    public function withToken(#[SensitiveParameter] string $token): self
    {
        return $this->withHeaders(['Authorization' => "Bearer {$token}"]);
    }

    public function withPassword(string $user, #[SensitiveParameter] string $password): self
    {
        return $this->withHeaders(['Authorization' => 'Basic '.base64_encode("{$user}:{$password}")]);
    }

    public function timeout(float $seconds): self
    {
        return clone($this, ['timeout' => $seconds]);
    }

    /**
     * Try again when no answer arrives, or when the server says it cannot
     * answer now. The pause doubles every time.
     */
    public function retry(int $tries, int $milliseconds = 200): self
    {
        return clone($this, ['tries' => $tries, 'pause' => $milliseconds]);
    }

    /** @param array<string, mixed> $query */
    public function get(string $url, array $query = []): IncomingResponse
    {
        return $this->send($this->request(Method::Get, $url, query: $query));
    }

    /** @param array<array-key, mixed> $json */
    public function post(string $url, array $json = []): IncomingResponse
    {
        return $this->send($this->request(Method::Post, $url, $json));
    }

    /** @param array<array-key, mixed> $json */
    public function put(string $url, array $json = []): IncomingResponse
    {
        return $this->send($this->request(Method::Put, $url, $json));
    }

    /** @param array<array-key, mixed> $json */
    public function patch(string $url, array $json = []): IncomingResponse
    {
        return $this->send($this->request(Method::Patch, $url, $json));
    }

    public function delete(string $url): IncomingResponse
    {
        return $this->send($this->request(Method::Delete, $url));
    }

    /**
     * Post the data as an HTML form does.
     *
     * @param array<string, mixed> $form
     */
    public function form(string $url, array $form): IncomingResponse
    {
        return $this->send($this->request(Method::Post, $url)->withBody(http_build_query($form), 'application/x-www-form-urlencoded'));
    }

    public function download(string $url, string $path): IncomingResponse
    {
        return $this->send($this->request(Method::Get, $url)->savedTo($path))->throw();
    }

    /**
     * Prepare a request to send together with others, with all().
     *
     * @param array<array-key, mixed>|null $json
     * @param array<string, mixed> $query
     */
    public function request(Method $method, string $url, ?array $json = null, array $query = []): OutgoingRequest
    {
        $url = preg_match('#^https?://#i', $url) === 1 || $this->baseUrl === '' ? $url : $this->baseUrl.'/'.ltrim($url, '/');
        $headers = ['User-Agent' => 'Ardesia', 'Accept' => 'application/json', ...($json === null ? [] : ['Content-Type' => 'application/json']), ...$this->headers];

        return new OutgoingRequest(
            $method,
            $query === [] ? $url : $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query, encoding_type: PHP_QUERY_RFC3986),
            new Headers($headers),
            $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
            $this->timeout,
        );
    }

    /** @throws HttpClientException when no answer arrives */
    public function send(OutgoingRequest $request): IncomingResponse
    {
        $answer = $this->all([$request])[0];

        return $answer instanceof IncomingResponse ? $answer : throw $answer;
    }

    /**
     * Send many requests at the same time.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, OutgoingRequest> $requests
     *
     * @return array<TKey, IncomingResponse|HttpClientException> an exception where no answer arrived
     */
    public function all(array $requests): array
    {
        $answers = $this->transport->send($requests);

        for ($try = 1; $try < $this->tries; $try++) {
            $again = array_intersect_key($requests, array_filter($answers, self::isWorthRetrying(...)));

            if ($again === []) {
                break;
            }

            usleep(1000 * $this->pause * 2 ** ($try - 1));
            $answers = array_replace($answers, $this->transport->send($again));
        }

        return $answers;
    }

    private static function isWorthRetrying(IncomingResponse|HttpClientException $answer): bool
    {
        return $answer instanceof HttpClientException || in_array($answer->status, [408, 429, 500, 502, 503, 504], true);
    }
}
