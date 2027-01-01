<?php

declare(strict_types=1);

namespace Ardesia\Auth;

use Ardesia\Cache\RateLimiter;
use Ardesia\Container\Container;
use Ardesia\Container\Scoped;
use Ardesia\Http\HttpException;
use Ardesia\Models\Model;
use Ardesia\Security\Hash;
use Ardesia\Session\Session;
use LogicException;
use SensitiveParameter;

/**
 * Who is making this request. Lives as long as the request does.
 */
#[Scoped]
final class Auth
{
    private const string KEY = '_user';

    private const int ATTEMPTS = 5;

    private (Model&Authenticatable)|null $user = null;

    private bool $isResolved = false;

    public function __construct(private readonly AuthConfig $config, private readonly Container $scope, private readonly RateLimiter $limiter)
    {
    }

    public function user(): (Model&Authenticatable)|null
    {
        if (! $this->isResolved) {
            $this->isResolved = true;
            $this->user = $this->fromSession();
        }

        return $this->user;
    }

    public function userOrFail(): Model&Authenticatable
    {
        return $this->user() ?? throw new HttpException(401, 'You have to log in first.');
    }

    public function id(): int|string|null
    {
        return $this->user()?->key();
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Log in with a name and a password. After five failures the same name
     * from the same address has to wait a minute.
     *
     * @param bool $remember keep the login for days instead of until the session ends
     *
     * @throws HttpException 429 when there were too many attempts
     */
    public function attempt(string $username, #[SensitiveParameter] string $password, string $address = '', bool $remember = false): bool
    {
        $name = 'login:'.mb_strtolower($username).'|'.$address;

        // Counted before the password is checked: many attempts sent at the same moment would all find the count at zero.
        if ($this->limiter->hit($name, self::ATTEMPTS, 60) < 0) {
            throw new HttpException(429, 'Too many attempts. Try again in a minute.', ['Retry-After' => (string) $this->limiter->secondsLeft(60)]);
        }

        $user = $this->config->model::query()->where($this->config->username, $username)->first();
        $hash = $user?->passwordHash();

        // Without a user the same time is spent: the answer must not tell which names exist.
        $matches = Hash::check($password, $hash ?? self::unknownUserHash());

        if ($user === null || $hash === null || ! $matches) {
            return false;
        }

        $this->limiter->clear($name, 60);
        $this->login($user, $remember);

        return true;
    }

    /** Log in somebody already identified in another way. */
    public function login(Model&Authenticatable $user, bool $remember = false): void
    {
        $session = $this->session();
        $session->regenerate();
        $session->keepFor($remember ? $this->config->rememberDays * 86400 : null);
        $session->put(self::KEY, ['id' => $user->key() ?? throw new LogicException('Only a saved user can log in.'), 'mark' => self::mark($user)]);
        $this->use($user);
    }

    public function logout(): void
    {
        $this->session()->invalidate();
        $this->isResolved = true;
        $this->user = null;
    }

    /** Act as this user for the current request only, as a token does. */
    public function use(Model&Authenticatable $user): void
    {
        $this->isResolved = true;
        $this->user = $user;
    }

    private function fromSession(): (Model&Authenticatable)|null
    {
        $login = $this->scope->has(Session::class) ? $this->session()->get(self::KEY) : null;
        $id = is_array($login) ? $login['id'] ?? null : null;

        if (! is_array($login) || (! is_int($id) && ! is_string($id))) {
            return null;
        }

        $user = $this->config->model::find($id);

        // Changing the password logs out every other device.
        return $user !== null && hash_equals(self::mark($user), is_string($login['mark'] ?? null) ? $login['mark'] : '') ? $user : null;
    }

    private function session(): Session
    {
        return $this->scope->has(Session::class)
            ? $this->scope->make(Session::class)
            : throw new LogicException('Logging in needs a session: add the StartSession middleware to the route.');
    }

    private static function mark(Authenticatable $user): string
    {
        return substr(hash('sha256', $user->passwordHash() ?? ''), 0, 16);
    }

    private static function unknownUserHash(): string
    {
        static $hash = null;

        /** @var string */
        return $hash ??= Hash::make('nobody');
    }
}
