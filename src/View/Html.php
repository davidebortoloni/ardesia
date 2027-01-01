<?php

declare(strict_types=1);

namespace Ardesia\View;

use Stringable;

/** Markup that is already safe. Templates print it as it is. */
final readonly class Html implements Stringable
{
    public function __construct(private string $html = '')
    {
    }

    public function isEmpty(): bool
    {
        return $this->html === '';
    }

    public function __toString(): string
    {
        return $this->html;
    }

    /** Text that can go anywhere in a page, also between the quotes of an attribute. */
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5);
    }
}
