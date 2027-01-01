<?php

declare(strict_types=1);

namespace Ardesia\Testing;

use Ardesia\Database\Database;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

/**
 * Use it in the tests that need a database: every test finds the tables made by
 * the migrations, and what it writes is undone at the end.
 *
 * @phpstan-require-extends TestCase
 */
trait CleanDatabase
{
    #[Before(50)]
    protected function startWithACleanDatabase(): void
    {
        TestDatabase::start($this->app);
    }

    #[After(50)]
    protected function undoWhatTheTestWrote(): void
    {
        $this->app->container->make(Database::class)->connection()->endTest();
    }
}
