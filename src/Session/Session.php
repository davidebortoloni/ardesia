<?php

declare(strict_types=1);

namespace Ardesia\Session;

use Ardesia\Http\Input;
use Ardesia\Support\Str;

/**
 * What the application remembers about one visitor between requests.
 */
final class Session
{
    private const string FLASHED = '_flashed';

    private const string ERRORS = '_errors';

    private const string INPUT = '_input';

    private const string SECONDS = '_seconds';

    private bool $isChanged = false;

    /** @var list<string> the ids to delete when the session is saved */
    private array $abandoned = [];

    /** @param array<string, mixed> $data */
    public function __construct(public private(set) string $id, private array $data = [], public readonly bool $isNew = true)
    {
    }

    public static function start(SessionStore $store, ?string $id): self
    {
        // An id that we did not create is never accepted, or an attacker could choose it.
        $data = $id !== null && preg_match('/^[A-Za-z0-9]{40}$/D', $id) === 1 ? $store->read($id) : null;

        return $data === null ? new self(Str::random(40)) : new self((string) $id, $data, false);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    /** @param scalar|array<array-key, mixed>|null $value */
    public function put(string $key, string|int|float|bool|array|null $value): void
    {
        $this->data[$key] = $value;
        $this->isChanged = true;
    }

    /**
     * Keep a value only until the next request, as a message after a redirect.
     *
     * @param scalar|array<array-key, mixed>|null $value
     */
    public function flash(string $key, string|int|float|bool|array|null $value): void
    {
        $this->put($key, $value);
        $flashed = $this->data[self::FLASHED] ?? [];
        $this->data[self::FLASHED] = [...(is_array($flashed) ? $flashed : []), $key => 'new'];
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    public function forget(string ...$keys): void
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->data)) {
                unset($this->data[$key]);
                $this->isChanged = true;
            }
        }
    }

    /**
     * Keep the errors of a form and what was written in it, to show it again.
     *
     * @param array<string, list<string>> $errors
     * @param array<array-key, mixed> $input
     */
    public function flashForm(array $errors, array $input): void
    {
        $this->flash(self::ERRORS, $errors);
        $this->flash(self::INPUT, self::withoutSecrets($input));
    }

    /** @return array<string, list<string>> the errors of the form just sent, by field */
    public function errors(): array
    {
        /** @var array<string, list<string>> */
        return is_array($this->data[self::ERRORS] ?? null) ? $this->data[self::ERRORS] : [];
    }

    /** What was written in a field of the form just sent. */
    public function old(string $field, mixed $default = null): mixed
    {
        $input = $this->data[self::INPUT] ?? null;

        return new Input(is_array($input) ? $input : [])->get($field, $default);
    }

    /** Change the id, keeping the data. Done at login, so that an id known before is useless after. */
    public function regenerate(): void
    {
        $this->abandoned[] = $this->id;
        $this->id = Str::random(40);
        $this->isChanged = true;
    }

    /** How long this session lasts without a request; null for the time in the configuration. */
    public function keepFor(?int $seconds): void
    {
        if ($seconds === null) {
            $this->forget(self::SECONDS);
        } else {
            $this->put(self::SECONDS, $seconds);
        }
    }

    public function seconds(int $default): int
    {
        return is_int($this->data[self::SECONDS] ?? null) ? $this->data[self::SECONDS] : $default;
    }

    /** Forget everything, and start again with a new id. */
    public function invalidate(): void
    {
        $this->data = [];
        $this->regenerate();
    }

    /** @return bool whether there is a session to keep */
    public function save(SessionStore $store, int $seconds): bool
    {
        $this->ageFlashed();

        foreach ($this->abandoned as $id) {
            $store->delete($id);
        }

        // Visitors without anything to remember do not get a session at all.
        if ($this->data === [] && $this->isNew && ! $this->isChanged) {
            return false;
        }

        $store->write($this->id, $this->data, $seconds);

        return true;
    }

    /**
     * Passwords and files never go in the session.
     *
     * @param array<array-key, mixed> $input
     *
     * @return array<array-key, mixed>
     */
    private static function withoutSecrets(array $input): array
    {
        $kept = [];

        foreach ($input as $key => $value) {
            if (preg_match('/password|secret|token|card|cvc/i', (string) $key) !== 1 && (is_scalar($value) || is_array($value))) {
                $kept[$key] = is_array($value) ? self::withoutSecrets($value) : $value;
            }
        }

        return $kept;
    }

    private function ageFlashed(): void
    {
        $flashed = is_array($this->data[self::FLASHED] ?? null) ? $this->data[self::FLASHED] : [];
        $keep = [];

        foreach ($flashed as $key => $age) {
            if ($age === 'new') {
                $keep[$key] = 'old';
            } else {
                unset($this->data[$key]);
            }
        }

        if ($keep === []) {
            unset($this->data[self::FLASHED]);
        } else {
            $this->data[self::FLASHED] = $keep;
        }
    }
}
