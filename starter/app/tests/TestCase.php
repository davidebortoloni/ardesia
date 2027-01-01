<?php

declare(strict_types=1);

namespace Tests;

use Ardesia\Foundation\Application;
use Ardesia\Testing\TestCase as ArdesiaTestCase;

abstract class TestCase extends ArdesiaTestCase
{
    protected function application(): Application
    {
        /** @var Application */
        return require __DIR__.'/../bootstrap/app.php';
    }
}
