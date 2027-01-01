<?php

declare(strict_types=1);

namespace Ardesia\Session;

use Ardesia\Support\Clock;

/** One file for each session, fine for a single server. */
final readonly class FileStore implements SessionStore
{
    public function __construct(private string $directory)
    {
    }

    public function read(string $id): ?array
    {
        $content = @file_get_contents($this->path($id));
        $session = $content === false ? null : json_decode($content, true);

        if (! is_array($session) || ! is_array($session['data'] ?? null) || ($session['expires'] ?? 0) < Clock::timestamp()) {
            return null;
        }

        /** @var array<string, mixed> */
        return $session['data'];
    }

    public function write(string $id, array $data, int $seconds): void
    {
        is_dir($this->directory) || @mkdir($this->directory, 0700, true);

        // Written aside and then renamed, so that nobody can read half a file.
        $temporary = $this->path($id).'.'.bin2hex(random_bytes(4));
        file_put_contents($temporary, json_encode(['expires' => Clock::timestamp() + $seconds, 'data' => $data], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        rename($temporary, $this->path($id));

        if (random_int(1, 200) === 1) {
            $this->deleteOld($seconds);
        }
    }

    public function delete(string $id): void
    {
        @unlink($this->path($id));
    }

    private function deleteOld(int $seconds): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            if ((int) @filemtime($file) < Clock::timestamp() - $seconds) {
                @unlink($file);
            }
        }
    }

    /** The name is a hash: whoever lists the files does not learn the ids in the cookies. */
    private function path(string $id): string
    {
        return $this->directory.'/'.hash('sha256', $id);
    }
}
