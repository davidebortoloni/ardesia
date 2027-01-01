<?php

declare(strict_types=1);

use Ardesia\Routing\Router;
use Ardesia\View\View;

// The pages. They have a session, and refuse the forms sent by other sites.
return static function (Router $route): void {
    $route->get('/', static fn (): View => new View('home'))->name('home');
};
