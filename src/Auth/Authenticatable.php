<?php

declare(strict_types=1);

namespace Ardesia\Auth;

/** Somebody who can log in. Usually the User model. */
interface Authenticatable
{
    public function key(): int|string|null;

    /** The hash of the password; null for who logs in only in other ways. */
    public function passwordHash(): ?string;
}
