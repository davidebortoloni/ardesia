<?php

declare(strict_types=1);

namespace Ardesia\View;

use Ardesia\Container\Container;
use Ardesia\Container\Scoped;

/** Writes pages from templates, for the request or the job that is running. */
#[Scoped]
final readonly class Views
{
    public function __construct(private Templates $templates, private Container $scope)
    {
    }

    public function exists(string $name): bool
    {
        return $this->templates->exists($name);
    }

    public function render(View|string $view, mixed ...$data): string
    {
        $view = is_string($view) ? new View($view, ...$data) : $view;

        return new Rendering($this->templates, $this->scope)->write($view->name, $view->data);
    }
}
