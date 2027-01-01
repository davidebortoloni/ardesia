<?php

declare(strict_types=1);

namespace Ardesia\Http;

use finfo;
use RuntimeException;

final readonly class UploadedFile
{
    public function __construct(
        public string $path,
        /** Chosen by the client: show it, never use it as a path. */
        public string $clientName,
        public int $size,
        public int $error = UPLOAD_ERR_OK,
    ) {
    }

    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK && is_file($this->path);
    }

    /** Detected from the contents, not from what the client declared. */
    public function mimeType(): string
    {
        return new finfo(FILEINFO_MIME_TYPE)->file($this->path) ?: 'application/octet-stream';
    }

    public function contents(): string
    {
        return file_get_contents($this->path) ?: '';
    }

    public function moveTo(string $target): void
    {
        $moved = is_uploaded_file($this->path) ? move_uploaded_file($this->path, $target) : rename($this->path, $target);

        if (! $moved) {
            throw new RuntimeException("The uploaded file could not be moved to [{$target}].");
        }
    }

    /**
     * Turns PHP's inverted $_FILES layout into the same shape as the form.
     *
     * @param array<array-key, mixed> $files
     *
     * @return array<array-key, mixed>
     */
    public static function tree(array $files): array
    {
        $tree = [];

        foreach ($files as $name => $file) {
            if (is_array($file)) {
                $tree[$name] = self::node($file['tmp_name'] ?? null, $file['name'] ?? null, $file['size'] ?? null, $file['error'] ?? null);
            }
        }

        return array_filter($tree, static fn (mixed $node): bool => $node !== null);
    }

    private static function node(mixed $path, mixed $name, mixed $size, mixed $error): mixed
    {
        if (is_array($path) && is_array($name) && is_array($size) && is_array($error)) {
            $nodes = [];

            foreach ($path as $key => $child) {
                $nodes[$key] = self::node($child, $name[$key] ?? null, $size[$key] ?? null, $error[$key] ?? null);
            }

            return array_filter($nodes, static fn (mixed $node): bool => $node !== null);
        }

        // An empty file field is the same as no file.
        if (! is_string($path) || ! is_string($name) || ! is_int($size) || ! is_int($error) || $error === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return new self($path, $name, $size, $error);
    }
}
