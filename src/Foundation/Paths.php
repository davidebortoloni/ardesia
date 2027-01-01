<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

final readonly class Paths
{
    public function __construct(public string $base)
    {
    }

    public function to(string $path): string
    {
        return $this->base.'/'.ltrim($path, '/');
    }

    public function storage(string $path = ''): string
    {
        return rtrim($this->to('storage/'.ltrim($path, '/')), '/');
    }
}
