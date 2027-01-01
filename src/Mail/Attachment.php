<?php

declare(strict_types=1);

namespace Ardesia\Mail;

use finfo;
use InvalidArgumentException;

final readonly class Attachment
{
    /** @param string|null $id for pictures shown inside the message, as <img src="cid:logo"> */
    public function __construct(public string $name, public string $content, public string $type = 'application/octet-stream', public ?string $id = null)
    {
        if (preg_match('/[\x00-\x1f\x7f]/', $name.$type.$id) === 1) {
            throw new InvalidArgumentException('The name of an attachment cannot contain control characters.');
        }
    }

    public static function file(string $path, ?string $name = null, ?string $id = null): self
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        return $content === false
            ? throw new InvalidArgumentException("The file [{$path}] cannot be read.")
            : new self($name ?? basename($path), $content, new finfo(FILEINFO_MIME_TYPE)->buffer($content) ?: 'application/octet-stream', $id);
    }
}
