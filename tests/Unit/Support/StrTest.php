<?php

declare(strict_types=1);

namespace Ardesia\Tests\Unit\Support;

use Ardesia\Support\Str;
use Ardesia\Support\Uuid;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StrTest extends TestCase
{
    #[Test]
    public function names_change_case(): void
    {
        self::assertSame('user_id', Str::snake('userId'));
        self::assertSame('http_request', Str::snake('HTTPRequest'));
        self::assertSame('userId', Str::camel('user_id'));
        self::assertSame('UserId', Str::studly('user-id'));
        self::assertSame('user-id', Str::kebab('UserId'));
    }

    #[Test]
    public function words_become_plural(): void
    {
        $words = ['post' => 'posts', 'category' => 'categories', 'box' => 'boxes', 'day' => 'days', 'blog_person' => 'blog_people', 'news' => 'news'];

        self::assertSame(array_values($words), array_map(Str::plural(...), array_keys($words)));
    }

    #[Test]
    public function slugs_are_plain_ascii(): void
    {
        self::assertSame('citta-nuova-2027', Str::slug(' Città nuova: 2027! '));
    }

    #[Test]
    public function random_text_has_the_length_asked(): void
    {
        self::assertMatchesRegularExpression('/^[A-Za-z0-9]{100}$/', Str::random(100));
    }

    #[Test]
    public function uuids_follow_the_time(): void
    {
        $first = Uuid::v7();
        usleep(2000);

        self::assertTrue(Uuid::isValid($first));
        self::assertSame('7', $first[14]);
        self::assertGreaterThan($first, Uuid::v7());
    }
}
