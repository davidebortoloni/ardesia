<?php

declare(strict_types=1);

namespace Ardesia\Files;

use Ardesia\Http\Headers;
use Ardesia\Http\Method;
use Ardesia\HttpClient\HttpClient;
use Ardesia\HttpClient\IncomingResponse;
use Ardesia\HttpClient\OutgoingRequest;
use finfo;
use RuntimeException;
use SimpleXMLElement;

final readonly class S3Disk implements Disk
{
    private const array TYPES = ['css' => 'text/css', 'csv' => 'text/csv', 'js' => 'text/javascript', 'json' => 'application/json', 'svg' => 'image/svg+xml', 'txt' => 'text/plain'];

    private S3Signature $signature;

    private string $base;

    public function __construct(private S3Config $config, private HttpClient $http)
    {
        $this->signature = new S3Signature($config);
        $this->base = $config->baseUrl();
    }

    public function read(string $path): string
    {
        return $this->found($path, $this->send(Method::Get, $path))->body;
    }

    public function stream(string $path): mixed
    {
        $file = tmpfile() ?: throw new RuntimeException('A temporary file cannot be created.');
        $this->found($path, $this->send(Method::Get, $path, saveTo: stream_get_meta_data($file)['uri'] ?? ''));

        return $file;
    }

    public function write(string $path, mixed $content): void
    {
        $start = is_resource($content) ? (string) stream_get_contents($content, 1024, 0) : (is_string($content) ? substr($content, 0, 1024) : '');
        is_resource($content) && rewind($content);
        $type = self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? (new finfo(FILEINFO_MIME_TYPE)->buffer($start) ?: 'application/octet-stream');
        $this->send(Method::Put, $path, ['Content-Type' => $type], $content)->throw();
    }

    public function exists(string $path): bool
    {
        return $this->send(Method::Head, $path)->isOk();
    }

    public function delete(string $path): void
    {
        $this->send(Method::Delete, $path)->throw();
    }

    public function copy(string $from, string $to): void
    {
        $this->found($from, $this->send(Method::Put, $to, ['x-amz-copy-source' => "/{$this->config->bucket}/".Path::encode(Path::clean($from))]));
    }

    public function move(string $from, string $to): void
    {
        $this->copy($from, $to);
        $this->delete($from);
    }

    public function size(string $path): int
    {
        return (int) $this->found($path, $this->send(Method::Head, $path))->header('Content-Length');
    }

    public function list(string $directory = '', bool $deep = false): array
    {
        $directory = Path::clean($directory);
        $query = ['list-type' => '2', 'prefix' => $directory === '' ? '' : "{$directory}/", ...($deep ? [] : ['delimiter' => '/'])];
        $paths = [];

        do {
            $page = new SimpleXMLElement($this->send(Method::Get, '', query: $query)->throw()->body);

            foreach ($page->Contents as $file) {
                $paths[] = (string) $file->Key;
            }

            $query['continuation-token'] = (string) $page->NextContinuationToken;
        } while ($query['continuation-token'] !== '');

        sort($paths);

        return $paths;
    }

    public function url(string $path): string
    {
        return $this->config->url === null ? $this->address($path) : rtrim($this->config->url, '/').'/'.Path::encode(Path::clean($path));
    }

    public function temporaryUrl(string $path, int $seconds): string
    {
        return $this->signature->url($this->address($path), $seconds);
    }

    private function address(string $path): string
    {
        return "{$this->base}/".Path::encode(Path::clean($path));
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $query
     */
    private function send(Method $method, string $path, array $headers = [], mixed $body = '', array $query = [], ?string $saveTo = null): IncomingResponse
    {
        $url = $this->address($path);
        $hash = is_string($body) ? hash('sha256', $body) : null;

        return $this->http->send(new OutgoingRequest(
            $method,
            $query === [] ? $url : "{$url}?".S3Signature::query($query),
            new Headers($this->signature->headers($method->value, $url, $query, $headers, $hash)),
            is_resource($body) || is_string($body) ? $body : '',
            timeout: 300,
            saveTo: $saveTo,
        ));
    }

    private function found(string $path, IncomingResponse $response): IncomingResponse
    {
        return $response->status === 404 ? throw new FileNotFound($path) : $response->throw();
    }
}
