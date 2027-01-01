<?php

declare(strict_types=1);

namespace Ardesia\Http;

/**
 * The border with PHP's web server interface: superglobals in, headers and body out.
 */
final class Sapi
{
    public static function request(): Request
    {
        $server = new Input($_SERVER);
        $headers = [];

        foreach ($_SERVER as $name => $value) {
            if (is_string($name) && is_string($value)) {
                if (str_starts_with($name, 'HTTP_')) {
                    $headers[strtr(substr($name, 5), '_', '-')] = $value;
                } elseif ($name === 'CONTENT_TYPE' || $name === 'CONTENT_LENGTH') {
                    $headers[strtr($name, '_', '-')] = $value;
                }
            }
        }

        $path = parse_url('http://host'.$server->string('REQUEST_URI', '/'), PHP_URL_PATH);

        return new Request(
            method: Method::tryFrom($server->string('REQUEST_METHOD', 'GET')) ?? throw new HttpException(405),
            path: is_string($path) ? $path : '/',
            query: $_GET,
            form: $_POST,
            cookies: $_COOKIE,
            files: UploadedFile::tree($_FILES),
            headers: new Headers($headers),
            body: file_get_contents('php://input') ?: '',
            scheme: in_array($server->string('HTTPS', 'off'), ['off', ''], true) ? 'http' : 'https',
            host: $server->string('HTTP_HOST', 'localhost'),
            ip: $server->string('REMOTE_ADDR', '127.0.0.1'),
        );
    }

    public static function send(Response $response): void
    {
        http_response_code($response->status);

        // The version of PHP is nobody's business.
        header_remove('X-Powered-By');

        foreach ($response->headers->all() as $name => $values) {
            foreach ($values as $index => $value) {
                header("{$name}: {$value}", $index === 0);
            }
        }

        if ($response->stream !== null) {
            ($response->stream)();
        } else {
            echo $response->body;
        }
    }
}
