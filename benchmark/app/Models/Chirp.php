<?php

declare(strict_types=1);

namespace App\Models;

use Ardesia\Models\BelongsTo;
use Ardesia\Models\Model;
use DateTimeImmutable;

final class Chirp extends Model
{
    public int $id;

    public string $text;

    public int $authorId;

    public ?DateTimeImmutable $createdAt = null;

    public ?DateTimeImmutable $updatedAt = null;

    #[BelongsTo]
    public Author $author;
}
