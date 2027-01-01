<?php

declare(strict_types=1);

namespace Ardesia\Files;

final readonly class LocalConfig
{
    /** @param string|null $url where the web server shows the directory; null keeps the files private */
    public function __construct(public string $directory, public ?string $url = null)
    {
    }
}
