<?php

declare(strict_types=1);

namespace Database\Seeders;

use Ardesia\Database\Seeder;
use Database\Factories\UserFactory;

/** What "php ardesia db:seed" writes in an empty database. */
final readonly class DatabaseSeeder implements Seeder
{
    public function run(): void
    {
        new UserFactory()->create(name: 'Ada', email: 'ada@example.test');
        new UserFactory()->many(9);
    }
}
