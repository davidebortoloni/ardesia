<?php

declare(strict_types=1);

namespace Ardesia\Security;

use RuntimeException;
use SensitiveParameter;

/**
 * Encrypts text that only this application can read, and signs text that
 * anybody can read but nobody else can write.
 */
final readonly class Encrypter
{
    private const string CIPHER = 'aes-256-gcm';

    private string $encryptionKey;

    private string $signingKey;

    /** @param string $key 32 random bytes, or base64: followed by them, as key:generate writes it */
    public function __construct(#[SensitiveParameter] string $key)
    {
        $bytes = str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;

        if (strlen($bytes) !== 32) {
            throw new RuntimeException($key === ''
                ? 'The application has no key. Create one with "php ardesia key:generate".'
                : 'The key of the application must be 32 bytes long. Create one with "php ardesia key:generate".');
        }

        // Two jobs, two keys: a signature can never help to read an encrypted text.
        $this->encryptionKey = hash_hkdf('sha256', $bytes, 32, 'ardesia.encryption');
        $this->signingKey = hash_hkdf('sha256', $bytes, 32, 'ardesia.signing');
    }

    /** @param string $purpose text encrypted for one purpose cannot be read for another */
    public function encrypt(#[SensitiveParameter] string $text, string $purpose = ''): string
    {
        $nonce = random_bytes(12);
        $encrypted = openssl_encrypt($text, self::CIPHER, $this->encryptionKey, OPENSSL_RAW_DATA, $nonce, $tag, $purpose);

        return self::encode($nonce.$tag.$encrypted);
    }

    /** @return string|null null when the text was not written by this application, or was changed */
    public function decrypt(string $encrypted, string $purpose = ''): ?string
    {
        $bytes = self::decode($encrypted);

        if ($bytes === null || strlen($bytes) < 28) {
            return null;
        }

        $text = openssl_decrypt(substr($bytes, 28), self::CIPHER, $this->encryptionKey, OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), $purpose);

        return $text === false ? null : $text;
    }

    public function sign(string $text): string
    {
        return self::encode(hash_hmac('sha256', $text, $this->signingKey, true));
    }

    public function isSigned(string $text, string $signature): bool
    {
        return hash_equals($this->sign($text), $signature);
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function decode(string $text): ?string
    {
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);

        return $bytes === false ? null : $bytes;
    }
}
