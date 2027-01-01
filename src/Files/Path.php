<?php

declare(strict_types=1);

namespace Ardesia\Files;

use InvalidArgumentException;

final class Path
{
    /** The same path in its shortest form, refused if it tries to leave the disk. */
    public static function clean(string $path): string
    {
        $parts = array_filter(explode('/', str_replace('\\', '/', $path)), static fn (string $part): bool => $part !== '' && $part !== '.');

        if (in_array('..', $parts, true) || preg_match('/[\x00-\x1f\x7f]/', $path) === 1) {
            throw new InvalidArgumentException('A path cannot contain ".." or control characters.');
        }

        return implode('/', $parts);
    }

    /** For an address: every part is encoded, the slashes are not. */
    public static function encode(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
