<?php

declare(strict_types=1);

namespace App\Models;

use Ardesia\Auth\Authenticatable;
use Ardesia\Models\Hidden;
use Ardesia\Models\Model;
use Ardesia\Security\Hash;
use DateTimeImmutable;

final class User extends Model implements Authenticatable
{
    public int $id;

    public string $name;

    public string $email;

    /** Whoever sets it writes the password, the database receives its hash. */
    #[Hidden]
    public string $password {
        set => Hash::make($value);
    }

    public DateTimeImmutable $createdAt;

    public DateTimeImmutable $updatedAt;

    public function passwordHash(): string
    {
        return $this->password;
    }
}
