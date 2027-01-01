<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Ardesia\Testing\Factory;
use Ardesia\Testing\Fake;

/** @extends Factory<User> */
final readonly class UserFactory extends Factory
{
    protected function model(): string
    {
        return User::class;
    }

    protected function values(Fake $fake): array
    {
        return [
            'name' => $fake->name(),
            'email' => $fake->email(),
            'password' => 'correct horse battery',
        ];
    }
}
