<?php

declare(strict_types=1);

namespace Ardesia\Tests\Unit\Http;

use Ardesia\Http\Cookie;
use Ardesia\Http\Headers;
use Ardesia\Http\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    #[Test]
    public function json_keeps_types_and_readable_text(): void
    {
        $response = Response::json(['name' => 'Città', 'price' => 10.0, 'url' => 'https://a.test/b'], 201);

        self::assertSame('{"name":"Città","price":10.0,"url":"https://a.test/b"}', $response->body);
        self::assertSame(201, $response->status);
        self::assertSame('application/json', $response->headers->get('content-type'));
    }

    #[Test]
    public function cookies_are_safe_by_default(): void
    {
        $response = Response::noContent()->withCookie(new Cookie('id', 'a b', 60))->withCookie(Cookie::forget('old'));

        self::assertSame([
            'id=a%20b; Max-Age=60; Path=/; Secure; HttpOnly; SameSite=Lax',
            'old=; Max-Age=0; Path=/; Secure; HttpOnly; SameSite=Lax',
        ], $response->headers->all()['set-cookie']);
    }

    #[Test]
    public function a_header_cannot_smuggle_another_header(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Headers()->set('Location', "/home\r\nSet-Cookie: admin=1");
    }
}
