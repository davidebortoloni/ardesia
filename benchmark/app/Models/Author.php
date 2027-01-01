<?php

declare(strict_types=1);

namespace App\Models;

use Ardesia\Models\Model;
use DateTimeImmutable;

final class Author extends Model
{
    public int $id;

    public string $username;

    public ?DateTimeImmutable $createdAt = null;

    public ?DateTimeImmutable $updatedAt = null;
}
