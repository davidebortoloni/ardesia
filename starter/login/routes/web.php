<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\PasswordController;
use App\Controllers\SessionController;
use App\Controllers\SignupController;
use Ardesia\Auth\Authenticate;
use Ardesia\Cache\Throttle;
use Ardesia\Routing\Router;
use Ardesia\View\View;

// The pages. They have a session, and refuse the forms sent by other sites.
return static function (Router $route): void {
    $route->get('/', static fn (): View => new View('home'))->name('home');

    $route->get('/signup', [SignupController::class, 'show'])->name('signup');
    $route->post('/signup', [SignupController::class, 'store'])->middleware(Throttle::perMinute(10));

    $route->get('/login', [SessionController::class, 'show'])->name('login');
    $route->post('/login', [SessionController::class, 'store']);
    $route->post('/logout', [SessionController::class, 'destroy'])->name('logout');

    $route->get('/forgot-password', [PasswordController::class, 'ask'])->name('password.ask');
    $route->post('/forgot-password', [PasswordController::class, 'send'])->middleware(Throttle::perMinute(5));
    $route->get('/reset-password/{token}', [PasswordController::class, 'choose'])->name('password.choose');
    $route->post('/reset-password/{token}', [PasswordController::class, 'save'])->middleware(Throttle::perMinute(10, 'reset-password'));

    $route->middleware(Authenticate::class)->group(static function (Router $route): void {
        $route->get('/account', [AccountController::class, 'show'])->name('account');
    });
};
