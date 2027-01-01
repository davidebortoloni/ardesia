<?php

declare(strict_types=1);

namespace Ardesia\Files;

use Closure;
use FilesystemIterator;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/** A directory of this computer. */
final readonly class LocalDisk implements Disk
{
    /**
     * @param string|null $url the address of the directory, when the web server shows it
     * @param (Closure(string, int): string)|null $sign makes the temporary addresses
     */
    public function __construct(private string $root, private ?string $url = null, private ?Closure $sign = null)
    {
    }

    public function read(string $path): string
    {
        $content = is_file($this->path($path)) ? file_get_contents($this->path($path)) : false;

        return $content === false ? throw new FileNotFound($path) : $content;
    }

    public function stream(string $path): mixed
    {
        $file = is_file($this->path($path)) ? fopen($this->path($path), 'r') : false;

        return $file === false ? throw new FileNotFound($path) : $file;
    }

    public function write(string $path, mixed $content): void
    {
        $target = $this->path($path);
        $directory = dirname($target);

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("The directory [{$directory}] cannot be created.");
        }

        // Written aside and then renamed, so that nobody can read half a file.
        $temporary = $target.'.'.bin2hex(random_bytes(4)).'.part';

        if (file_put_contents($temporary, $content) === false || ! rename($temporary, $target)) {
            throw new RuntimeException("The file [{$path}] cannot be written.");
        }
    }

    public function exists(string $path): bool
    {
        return is_file($this->path($path));
    }

    public function delete(string $path): void
    {
        is_file($this->path($path)) && unlink($this->path($path));
    }

    public function copy(string $from, string $to): void
    {
        $this->write($to, $this->stream($from));
    }

    public function move(string $from, string $to): void
    {
        $this->copy($from, $to);
        $this->delete($from);
    }

    public function size(string $path): int
    {
        return is_file($this->path($path)) ? (int) filesize($this->path($path)) : throw new FileNotFound($path);
    }

    public function list(string $directory = '', bool $deep = false): array
    {
        $start = $this->path($directory);

        if (! is_dir($start)) {
            return [];
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($start, FilesystemIterator::SKIP_DOTS));
        $files->setMaxDepth($deep ? -1 : 0);
        $paths = [];

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && ! str_ends_with($file->getFilename(), '.part')) {
                $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($this->root) + 1));
            }
        }

        sort($paths);

        return $paths;
    }

    public function url(string $path): string
    {
        return $this->url === null
            ? throw new LogicException('The files of this disk are private: use temporaryUrl(), or send them from a controller.')
            : rtrim($this->url, '/').'/'.Path::encode(Path::clean($path));
    }

    public function temporaryUrl(string $path, int $seconds): string
    {
        return $this->sign === null ? throw new LogicException('This disk has no temporary addresses.') : ($this->sign)(Path::clean($path), $seconds);
    }

    /** The real path of a file, for what only works with files. */
    public function path(string $path = ''): string
    {
        $clean = Path::clean($path);

        return $clean === '' ? $this->root : "{$this->root}/{$clean}";
    }
}
