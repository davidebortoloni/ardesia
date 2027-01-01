<?php

declare(strict_types=1);

namespace Ardesia\Tests\Unit\Security;

use Ardesia\Security\Encrypter;
use Ardesia\Security\Hash;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EncrypterTest extends TestCase
{
    #[Test]
    public function only_the_same_key_and_purpose_can_read(): void
    {
        $encrypter = new Encrypter(str_repeat('a', 32));
        $secret = $encrypter->encrypt('città', 'address');

        self::assertSame('città', $encrypter->decrypt($secret, 'address'));
        self::assertNull($encrypter->decrypt($secret, 'name'));
        self::assertNull(new Encrypter(str_repeat('b', 32))->decrypt($secret, 'address'));
        self::assertNull($encrypter->decrypt(substr_replace($secret, $secret[20] === 'x' ? 'y' : 'x', 20, 1), 'address'));
        self::assertNull($encrypter->decrypt('nonsense'));
        self::assertNotSame($secret, $encrypter->encrypt('città', 'address'));
        self::assertSame('', $encrypter->decrypt($encrypter->encrypt('')));
    }

    #[Test]
    public function signatures_prove_the_author(): void
    {
        $encrypter = new Encrypter('base64:'.base64_encode(str_repeat('a', 32)));

        self::assertTrue($encrypter->isSigned('file=1', $encrypter->sign('file=1')));
        self::assertFalse($encrypter->isSigned('file=2', $encrypter->sign('file=1')));
    }

    #[Test]
    public function a_missing_key_says_how_to_create_it(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('key:generate');
        new Encrypter('');
    }

    #[Test]
    public function long_passwords_count_to_the_last_letter(): void
    {
        Hash::$cost = 4;
        $long = str_repeat('a', 80);

        self::assertTrue(Hash::check($long.'b', Hash::make($long.'b')));
        self::assertFalse(Hash::check($long.'c', Hash::make($long.'b')));
    }
}
