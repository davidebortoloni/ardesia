<?php

declare(strict_types=1);

// The router of PHP's own development server: files that exist are served as
// they are, everything else goes to the application.

$root = is_string($_SERVER['DOCUMENT_ROOT'] ?? null) ? $_SERVER['DOCUMENT_ROOT'] : '';
$address = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$path = rawurldecode((string) parse_url($address, PHP_URL_PATH));

if ($path !== '/' && ! str_contains($path, '..') && is_file($root.$path)) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';

require $root.'/index.php';
