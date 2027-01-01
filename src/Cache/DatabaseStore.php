<?php

declare(strict_types=1);

namespace Ardesia\Cache;

use Ardesia\Database\Database;
use Ardesia\Database\Query\Builder;
use Ardesia\Support\Clock;

/** A table with the columns key, value and expires_at (a number), shared by every server. */
final readonly class DatabaseStore implements Store
{
    public function __construct(private Database $database, private string $table = 'cache')
    {
    }

    public function get(string $key): ?string
    {
        $row = $this->row($key)->first();
        $value = $row['value'] ?? null;

        return is_string($value) && self::isAlive($row['expires_at'] ?? null) ? $value : null;
    }

    public function put(string $key, string $value, ?int $seconds): void
    {
        $this->table()->upsert(['key' => $key, 'value' => $value, 'expires_at' => self::expires($seconds)], ['key']);
    }

    public function add(string $key, string $value, ?int $seconds): bool
    {
        $this->deleteExpired($key);

        // Counting the inserted rows would not tell them apart on every database.
        $mark = bin2hex(random_bytes(8));
        $this->table()->insertOrIgnore(['key' => $key, 'value' => $mark, 'expires_at' => self::expires($seconds)]);

        return $this->row($key)->where('value', $mark)->update(['value' => $value]) === 1;
    }

    public function increment(string $key, int $by, ?int $seconds): int
    {
        $this->deleteExpired($key);

        return $this->database->transaction(function () use ($key, $by, $seconds): int {
            $this->table()->insertOrIgnore(['key' => $key, 'value' => '0', 'expires_at' => self::expires($seconds)]);
            $value = $this->row($key)->lock()->value('value');
            $total = (is_numeric($value) ? (int) $value : 0) + $by;
            $this->row($key)->update(['value' => (string) $total]);

            return $total;
        }, 3);
    }

    public function forgetIf(string $key, string $value): bool
    {
        return $this->row($key)->where('value', $value)->delete() === 1;
    }

    public function forget(string $key): void
    {
        $this->row($key)->delete();
    }

    public function flush(): void
    {
        $this->table()->delete();
    }

    /** @return Builder<array<string, mixed>> */
    private function table(): Builder
    {
        return $this->database->table($this->table);
    }

    /** @return Builder<array<string, mixed>> */
    private function row(string $key): Builder
    {
        return $this->table()->where('key', $key);
    }

    private function deleteExpired(string $key): void
    {
        $this->row($key)->where('expires_at', '<=', Clock::timestamp())->delete();
    }

    private static function expires(?int $seconds): ?int
    {
        return $seconds === null ? null : Clock::timestamp() + $seconds;
    }

    private static function isAlive(mixed $expires): bool
    {
        return $expires === null || (is_numeric($expires) && (int) $expires > Clock::timestamp());
    }
}
