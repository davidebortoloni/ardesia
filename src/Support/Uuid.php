<?php

declare(strict_types=1);

namespace Ardesia\Support;

final class Uuid
{
    /** A UUID that starts with the time, so new rows land at the end of an index. */
    public static function v7(): string
    {
        $bytes = substr(pack('J', (int) (microtime(true) * 1000)), 2).random_bytes(10);
        $bytes[6] = chr(ord($bytes[6]) & 0x0F | 0x70);
        $bytes[8] = chr(ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public static function isValid(string $text): bool
    {
        return preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $text) === 1;
    }
}
