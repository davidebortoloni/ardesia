<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Attribute;

/**
 * A password that is long enough and not one of the first a thief would try.
 * Length is what matters: symbols and capital letters are not required.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Password implements Rule
{
    private const array COMMON = ['password', 'passw0rd', 'qwerty', '12345678', '11111111', '00000000', 'abcdefgh', 'iloveyou', 'letmein', 'welcome', 'admin', 'football', 'princess', 'sunshine', 'dragon', 'monkey'];

    public function __construct(public int $min = 10)
    {
    }

    public function check(mixed $value, Context $context): ?Failure
    {
        $text = is_string($value) ? strtolower($value) : '';
        $rest = str_replace(self::COMMON, '', $text);
        $varied = count(array_unique(str_split($text))) >= 5;

        return mb_strlen($text) >= $this->min && $varied && strlen($rest) >= min(4, $this->min) ? null : new Failure('password', ['min' => $this->min]);
    }
}
