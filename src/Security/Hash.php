<?php

declare(strict_types=1);

namespace Ardesia\Security;

use SensitiveParameter;

/** Stores passwords so that nobody can read them, not even from the database. */
final class Hash
{
    /** Tests lower it: hashing is slow on purpose. */
    public static int $cost = 12;

    public static function make(#[SensitiveParameter] string $password): string
    {
        // bcrypt silently ignores what comes after 72 bytes: hash long passwords first.
        return password_hash(self::prepare($password), PASSWORD_BCRYPT, ['cost' => self::$cost]);
    }

    public static function check(#[SensitiveParameter] string $password, string $hash): bool
    {
        return password_verify(self::prepare($password), $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => self::$cost]);
    }

    private static function prepare(#[SensitiveParameter] string $password): string
    {
        return strlen($password) > 72 ? base64_encode(hash('sha384', $password, true)) : $password;
    }
}
