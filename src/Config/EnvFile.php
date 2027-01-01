<?php

declare(strict_types=1);

namespace Ardesia\Config;

/**
 * Reads the .env format: KEY=value, comments, quotes, and ${OTHER} references.
 */
final class EnvFile
{
    private const string LINE = <<<'REGEX'
        /^[ \t]*(?:export[ \t]+)?(?<key>[A-Za-z_][A-Za-z0-9_]*)[ \t]*=[ \t]*(?:"(?<double>(?:[^"\\]|\\.)*)"|'(?<single>[^']*)'|(?<plain>[^\r\n]*?))[ \t]*(?:(?<=[ \t"'])\#.*)?\r?$/m
        REGEX;

    /** @return array<string, string> */
    public static function parse(string $contents): array
    {
        $values = [];
        preg_match_all(self::LINE, $contents, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as $match) {
            $values[(string) $match['key']] = match (true) {
                $match['single'] !== null => $match['single'],
                $match['double'] !== null => self::expand(strtr($match['double'], ['\n' => "\n", '\"' => '"', '\\\\' => '\\']), $values),
                default => self::expand((string) $match['plain'], $values),
            };
        }

        return $values;
    }

    /** @param array<string, string> $values */
    private static function expand(string $value, array $values): string
    {
        return (string) preg_replace_callback(
            '/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/',
            static fn (array $match): string => $values[$match[1]] ?? (getenv($match[1]) ?: ''),
            $value,
        );
    }
}
