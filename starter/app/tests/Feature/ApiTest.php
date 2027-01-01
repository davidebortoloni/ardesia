<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ardesia\Auth\Tokens;
use Ardesia\Http\Method;
use Ardesia\Testing\CleanDatabase;
use Database\Factories\UserFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ApiTest extends TestCase
{
    use CleanDatabase;

    #[Test]
    public function a_token_says_who_is_calling(): void
    {
        $user = new UserFactory()->create(name: 'Ada');
        $token = $this->app->container->make(Tokens::class)->create($user, 'test');

        $this->json(Method::Get, '/api/me')->assertUnauthorized();
        $this->client->withToken($token);
        $this->json(Method::Get, '/api/me')->assertOk()->assertJson(['name' => 'Ada'])->assertDontSee('password');
    }
}
