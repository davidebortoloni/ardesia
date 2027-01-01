<?php

declare(strict_types=1);

use Ardesia\Foundation\Application;
use Ardesia\Security\PreventForgery;
use Ardesia\Session\StartSession;

return Application::configure(dirname(__DIR__))
    ->routes('routes/web.php', StartSession::class, PreventForgery::class)
    ->routes('routes/api.php')
    ->create();
