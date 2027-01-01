<?php

declare(strict_types=1);

namespace Ardesia\Auth;

use Ardesia\Database\Database;
use Ardesia\Database\Query\Builder;
use Ardesia\Models\Model;
use Ardesia\Support\Clock;
use Ardesia\Support\Str;
use DateTimeInterface;
use LogicException;

/**
 * Tokens for API clients. Only their hash is stored: a token can be read once,
 * when it is created.
 */
final readonly class Tokens
{
    public function __construct(private Database $database, private AuthConfig $config, private string $table = 'access_tokens')
    {
    }

    /** @return string the token to hand over, which cannot be read again */
    public function create(Model&Authenticatable $user, string $name, ?DateTimeInterface $expires = null): string
    {
        $secret = Str::random(48);
        $id = $this->query()->insertGetId([
            'user_id' => $user->key() ?? throw new LogicException('Only a saved user can have tokens.'),
            'name' => $name,
            'hash' => hash('sha256', $secret),
            'expires_at' => $expires,
            'created_at' => Clock::now(),
        ]);

        return "{$id}_{$secret}";
    }

    public function user(string $token): (Model&Authenticatable)|null
    {
        [$id, $secret] = [...explode('_', $token, 2), ''];

        if (! ctype_digit($id)) {
            return null;
        }

        $row = $this->query()->where('id', (int) $id)->first();
        $hash = is_string($row['hash'] ?? null) ? $row['hash'] : '';
        $owner = $row['user_id'] ?? null;
        $expires = $row['expires_at'] ?? null;

        if (! hash_equals($hash, hash('sha256', $secret)) || (! is_int($owner) && ! is_string($owner)) || (is_string($expires) && $expires <= Clock::now()->format('Y-m-d H:i:s'))) {
            return null;
        }

        return $this->config->model::find($owner);
    }

    public function revoke(string $token): void
    {
        $this->query()->where('id', (int) $token)->where('hash', hash('sha256', explode('_', $token, 2)[1] ?? ''))->delete();
    }

    public function revokeAll(Model&Authenticatable $user): void
    {
        $this->query()->where('user_id', $user->key())->delete();
    }

    /** @return Builder<array<string, mixed>> */
    private function query(): Builder
    {
        return $this->database->table($this->table);
    }
}
