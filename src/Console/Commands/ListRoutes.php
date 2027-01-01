<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Argument;
use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\Routing\Route;
use Ardesia\Routing\RouteCollection;

#[Command('route:list', 'List the routes of the application')]
final readonly class ListRoutes
{
    public function __invoke(Output $output, RouteCollection $routes, #[Argument('Show only the paths that contain this text')] string $filter = ''): void
    {
        $shown = array_filter($routes->all(), static fn (Route $route): bool => $filter === '' || str_contains($route->pattern->path, $filter));

        $output->table(['Method', 'Path', 'Name', 'Action'], array_map(static fn (Route $route): array => [
            implode('|', array_column($route->methods, 'value')),
            $route->pattern->path,
            $route->name ?? '',
            $route->target,
        ], array_values($shown)));
    }
}
