<?php

// Answers what it was asked, for the tests of the HTTP client.

declare(strict_types=1);

$path = parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);

match ($path) {
    '/redirect' => header('Location: /echo?moved=1', response_code: 302),
    '/slow' => usleep(400_000),
    '/busy' => http_response_code(503),
    '/file' => print(str_repeat('0123456789', 1000)),
    default => null,
};

if (in_array($path, ['/echo', '/slow'], true)) {
    header('Content-Type: application/json');
    header('X-Twice: one', false);
    header('X-Twice: two', false);
    echo json_encode([
        'method' => $_SERVER['REQUEST_METHOD'],
        'query' => $_GET,
        'form' => $_POST,
        'body' => file_get_contents('php://input'),
        'type' => $_SERVER['CONTENT_TYPE'] ?? null,
        'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    ]);
}
