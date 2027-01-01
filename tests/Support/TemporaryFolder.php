<?php

declare(strict_types=1);

namespace Ardesia\Tests\Support;

/** A folder that exists for one test. */
final readonly class TemporaryFolder
{
    public string $path;

    public function __construct()
    {
        $this->path = sys_get_temp_dir().'/ardesia-'.bin2hex(random_bytes(6));
        mkdir($this->path);
    }

    public function write(string $name, string $content): string
    {
        $file = "{$this->path}/{$name}";
        is_dir(dirname($file)) || mkdir(dirname($file), 0755, true);
        file_put_contents($file, $content);

        return $file;
    }

    public function read(string $name): string
    {
        return (string) file_get_contents("{$this->path}/{$name}");
    }

    /** @return list<string> */
    public function files(string $pattern): array
    {
        return glob("{$this->path}/{$pattern}") ?: [];
    }

    public function delete(?string $folder = null): void
    {
        $folder ??= $this->path;

        foreach (array_diff(scandir($folder) ?: [], ['.', '..']) as $name) {
            is_dir("{$folder}/{$name}") && ! is_link("{$folder}/{$name}") ? $this->delete("{$folder}/{$name}") : unlink("{$folder}/{$name}");
        }

        rmdir($folder);
    }
}
