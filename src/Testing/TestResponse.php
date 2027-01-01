<?php

declare(strict_types=1);

namespace Ardesia\Testing;

use Ardesia\Http\Input;
use Ardesia\Http\Response;
use Ardesia\Session\Session;
use PHPUnit\Framework\Assert;

/**
 * A response with the checks that tests need. Every check returns the
 * response, so they can follow each other.
 */
final readonly class TestResponse
{
    public int $status;

    public string $body;

    public function __construct(public Response $response, private ?Session $session = null)
    {
        $this->status = $response->status;
        $this->body = $response->stream === null ? $response->body : self::capture($response);
    }

    public function assertStatus(int $status): self
    {
        Assert::assertSame($status, $this->status, "The response is {$this->status} instead of {$status}: ".mb_substr(trim(strip_tags($this->body)), 0, 500));

        return $this;
    }

    public function assertOk(): self
    {
        return $this->assertStatus(200);
    }

    public function assertCreated(): self
    {
        return $this->assertStatus(201);
    }

    public function assertNoContent(): self
    {
        return $this->assertStatus(204);
    }

    public function assertUnauthorized(): self
    {
        return $this->assertStatus(401);
    }

    public function assertForbidden(): self
    {
        return $this->assertStatus(403);
    }

    public function assertNotFound(): self
    {
        return $this->assertStatus(404);
    }

    public function assertRedirect(?string $to = null): self
    {
        Assert::assertContains($this->status, [301, 302, 303, 307, 308], "The response is {$this->status}, not a redirect.");

        if ($to !== null) {
            Assert::assertSame($to, $this->header('Location'));
        }

        return $this;
    }

    public function assertSee(string $text): self
    {
        Assert::assertStringContainsString($text, $this->body);

        return $this;
    }

    public function assertDontSee(string $text): self
    {
        Assert::assertStringNotContainsString($text, $this->body);

        return $this;
    }

    public function header(string $name): ?string
    {
        return $this->response->headers->get($name);
    }

    public function assertHeader(string $name, ?string $value = null): self
    {
        Assert::assertTrue($this->response->headers->has($name), "The response has no [{$name}] header.");
        $value === null || Assert::assertSame($value, $this->header($name));

        return $this;
    }

    /** The decoded body, or one value inside of it: json('data.0.name'). */
    public function json(?string $path = null): mixed
    {
        Assert::assertJson($this->body);
        $data = json_decode($this->body, true);

        return $path === null ? $data : new Input(is_array($data) ? $data : [])->get($path);
    }

    /**
     * The body contains at least these values, by path: ['data.0.name' => 'Anna'].
     *
     * @param array<string, mixed> $expected
     */
    public function assertJson(array $expected): self
    {
        foreach ($expected as $path => $value) {
            Assert::assertSame($value, $this->json($path), "The value of [{$path}] is different.");
        }

        return $this;
    }

    public function assertJsonCount(int $count, ?string $path = null): self
    {
        $value = $this->json($path);
        Assert::assertIsArray($value);
        Assert::assertCount($count, $value);

        return $this;
    }

    /** These fields, and no others, were refused. Works for an API and for a form. */
    public function assertInvalid(string ...$fields): self
    {
        $errors = $this->status === 422 ? $this->json('errors') : $this->session?->errors();
        $found = is_array($errors) ? array_keys($errors) : [];
        sort($found);
        sort($fields);
        Assert::assertSame($fields, $found, 'The fields with an error are different.');

        return $this;
    }

    private static function capture(Response $response): string
    {
        ob_start();

        try {
            $response->stream === null || ($response->stream)();
        } finally {
            $body = (string) ob_get_clean();
        }

        return $body;
    }
}
