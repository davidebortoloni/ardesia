<?php

declare(strict_types=1);

namespace Ardesia\Files;

final readonly class FilesConfig
{
    /** @param array<string, LocalConfig|S3Config> $disks besides "private" and "public", which are always there */
    public function __construct(public string $default = 'private', public array $disks = [])
    {
    }
}
