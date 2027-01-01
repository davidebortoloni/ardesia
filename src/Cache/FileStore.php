<?php

declare(strict_types=1);

namespace Ardesia\Cache;

use Ardesia\Support\Clock;
use Closure;
use RuntimeException;

/**
 * One file for each value, on a single server. The first line is the moment
 * it expires. Every operation locks its file, so counters never lose a step.
 */
final readonly class FileStore implements Store
{
    public function __construct(private string $directory)
    {
    }

    public function get(string $key): ?string
    {
        $content = @file_get_contents($this->path($key));

        return $content === false ? null : self::valid($content);
    }

    public function put(string $key, string $value, ?int $seconds): void
    {
        $this->change($key, static fn (): array => [$value, $seconds]);
    }

    public function add(string $key, string $value, ?int $seconds): bool
    {
        $added = false;
        $this->change($key, static function (?string $current) use ($value, $seconds, &$added): ?array {
            $added = $current === null;

            return $added ? [$value, $seconds] : null;
        });

        return $added;
    }

    public function increment(string $key, int $by, ?int $seconds): int
    {
        $result = 0;
        $this->change($key, static function (?string $current, ?int $left) use ($by, $seconds, &$result): array {
            $result = (int) $current + $by;

            return [(string) $result, $current === null ? $seconds : $left];
        });

        return $result;
    }

    public function forgetIf(string $key, string $value): bool
    {
        $found = false;
        $this->change($key, static function (?string $current) use ($value, &$found): ?array {
            $found = $current === $value;

            return $found ? ['', 0] : null;
        });

        return $found;
    }

    public function forget(string $key): void
    {
        @unlink($this->path($key));
    }

    public function flush(): void
    {
        foreach (glob($this->directory.'/*/*') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * Read and write while holding the lock of the file.
     *
     * @param Closure(string|null, int|null): (array{string, int|null}|null) $change receives the value and the seconds it has left; null changes nothing
     */
    private function change(string $key, Closure $change): void
    {
        $path = $this->path($key);
        is_dir(dirname($path)) || @mkdir(dirname($path), 0755, true);
        $file = fopen($path, 'c+') ?: throw new RuntimeException("The cache file [{$path}] cannot be written.");

        try {
            flock($file, LOCK_EX);
            $content = (string) stream_get_contents($file);
            $expires = (int) strtok($content, "\n");
            $new = $change(self::valid($content), $expires === 0 ? null : $expires - Clock::timestamp());

            if ($new !== null) {
                [$value, $seconds] = $new;
                ftruncate($file, 0);
                rewind($file);
                fwrite($file, ($seconds === null ? 0 : Clock::timestamp() + $seconds)."\n".$value);
            }
        } finally {
            fclose($file);
        }
    }

    private static function valid(string $content): ?string
    {
        $end = strpos($content, "\n");

        if ($end === false) {
            return null;
        }

        $expires = (int) substr($content, 0, $end);

        return $expires !== 0 && $expires <= Clock::timestamp() ? null : substr($content, $end + 1);
    }

    private function path(string $key): string
    {
        $hash = hash('sha256', $key);

        return "{$this->directory}/".substr($hash, 0, 2)."/{$hash}";
    }
}
