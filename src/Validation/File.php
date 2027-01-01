<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Http\UploadedFile;
use Attribute;

/** The size and the kind of an uploaded file. The kind is read from the content, not from the name. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class File implements Rule
{
    /** @param list<string> $types as in image/png, or image/* */
    public function __construct(public ?int $maxKilobytes = null, public array $types = [])
    {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        if (! $value instanceof UploadedFile) {
            return new Failure('file');
        }

        if ($this->maxKilobytes !== null && $value->size > $this->maxKilobytes * 1024) {
            return new Failure('file.size', ['max' => $this->maxKilobytes]);
        }

        $type = $value->mimeType();
        $matches = $this->types === [] || array_any($this->types, static fn (string $allowed): bool => $allowed === $type || (str_ends_with($allowed, '/*') && str_starts_with($type, substr($allowed, 0, -1))));

        return $matches ? null : new Failure('file.type', ['allowed' => implode(', ', $this->types)]);
    }
}
