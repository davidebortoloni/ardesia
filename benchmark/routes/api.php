<?php

declare(strict_types=1);

use App\ChirpController;
use Ardesia\Routing\Router;

return static function (Router $route): void {
    $route->get('/api/v1/chirps', [ChirpController::class, 'index']);
    $route->get('/api/v1/chirps/{chirp}', [ChirpController::class, 'show']);
};
