<?php

declare(strict_types=1);

namespace Ardesia\View;

/**
 * A template with its data. Return it from a controller and the browser gets
 * the page: new View('posts.show', post: $post) is views/posts/show.chalk.php.
 */
final readonly class View
{
    public string $name;

    /** @var array<array-key, mixed> */
    public array $data;

    /** Every template has a $view already, so no data can have the name of the first parameter. */
    public function __construct(string $view, mixed ...$data)
    {
        $this->name = $view;
        $this->data = $data;
    }
}
