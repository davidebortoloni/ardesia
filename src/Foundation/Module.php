<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Ardesia\Container\Container;

/**
 * A part of the application that registers its services. Runs once per process.
 */
interface Module
{
    public function register(Container $container): void;
}
