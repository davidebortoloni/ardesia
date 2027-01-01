<?php

declare(strict_types=1);

namespace Ardesia\Database;

/** Fills the database with data to start from. */
interface Seeder
{
    /** The class that db:seed runs when it gets no name. */
    public const string DEFAULT = 'Database\Seeders\DatabaseSeeder';

    public function run(): void;
}
