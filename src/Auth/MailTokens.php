<?php

declare(strict_types=1);

namespace Ardesia\Auth;

use Ardesia\Models\Model;
use Ardesia\Security\Encrypter;
use Ardesia\Support\Clock;
use SensitiveParameter;

/**
 * Tokens for the links that go by mail: to choose a new password, to confirm an
 * address. Nothing is saved: a token stops working when its time is over, and
 * as soon as the password or the address of the user changes.
 */
final readonly class MailTokens
{
    public function __construct(private Encrypter $encrypter, private AuthConfig $config)
    {
    }

    /** @param string $purpose a token made for one purpose is refused for the others */
    public function create(Model&Authenticatable $user, string $purpose, int $minutes = 60): string
    {
        $content = ['id' => $user->key(), 'mark' => $this->mark($user), 'expires' => Clock::timestamp() + $minutes * 60];

        return $this->encrypter->encrypt(json_encode($content, JSON_THROW_ON_ERROR), "mail-token:{$purpose}");
    }

    public function user(#[SensitiveParameter] string $token, string $purpose): (Model&Authenticatable)|null
    {
        $content = json_decode($this->encrypter->decrypt($token, "mail-token:{$purpose}") ?? '', true);

        if (! is_array($content) || ($content['expires'] ?? 0) < Clock::timestamp()) {
            return null;
        }

        $id = $content['id'] ?? null;
        $user = is_int($id) || is_string($id) ? $this->config->model::find($id) : null;

        return $user !== null && $this->mark($user) === ($content['mark'] ?? null) ? $user : null;
    }

    private function mark(Model&Authenticatable $user): string
    {
        $address = $user->column($this->config->username);

        return hash('sha256', json_encode([$user->passwordHash(), is_scalar($address) ? (string) $address : ''], JSON_THROW_ON_ERROR));
    }
}
