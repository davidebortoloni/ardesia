<?php

declare(strict_types=1);

namespace Ardesia\Files;

/**
 * A place for files, on this computer or somewhere else. Paths are relative,
 * with slashes, and never leave the disk.
 */
interface Disk
{
    /** @throws FileNotFound */
    public function read(string $path): string;

    /**
     * For files too large to keep in memory.
     *
     * @return resource
     *
     * @throws FileNotFound
     */
    public function stream(string $path): mixed;

    /** @param string|resource $content */
    public function write(string $path, mixed $content): void;

    public function exists(string $path): bool;

    public function delete(string $path): void;

    public function copy(string $from, string $to): void;

    public function move(string $from, string $to): void;

    /**
     * @return int bytes
     *
     * @throws FileNotFound
     */
    public function size(string $path): int;

    /** @return list<string> the paths of the files, in order */
    public function list(string $directory = '', bool $deep = false): array;

    /** An address that anybody can open. */
    public function url(string $path): string;

    /** An address that stops working after some seconds. */
    public function temporaryUrl(string $path, int $seconds): string;
}
