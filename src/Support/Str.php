<?php

declare(strict_types=1);

namespace Ardesia\Support;

final class Str
{
    private const array IRREGULAR = [
        'person' => 'people', 'man' => 'men', 'woman' => 'women', 'child' => 'children', 'mouse' => 'mice', 'foot' => 'feet',
        'tooth' => 'teeth', 'datum' => 'data', 'medium' => 'media', 'index' => 'indexes', 'quiz' => 'quizzes', 'movie' => 'movies',
    ];

    private const array UNCOUNTABLE = ['news', 'series', 'species', 'equipment', 'information', 'money', 'sheep', 'fish', 'data', 'media', 'feedback', 'staff'];

    /** @var array<string, string> */
    private static array $snake = [];

    /** userId, UserId and "user id" become user_id. */
    public static function snake(string $text): string
    {
        return self::$snake[$text] ??= strtolower((string) preg_replace(['/([a-z\d])([A-Z])/', '/([A-Z]+)([A-Z][a-z])/', '/[\s-]+/'], ['$1_$2', '$1_$2', '_'], $text));
    }

    /** user_id and user-id become userId. */
    public static function camel(string $text): string
    {
        return lcfirst(self::studly($text));
    }

    /** user_id and user-id become UserId. */
    public static function studly(string $text): string
    {
        return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $text)));
    }

    public static function kebab(string $text): string
    {
        return str_replace('_', '-', self::snake($text));
    }

    /** Text for an address: "Città Nuova!" becomes citta-nuova. */
    public static function slug(string $text, string $separator = '-'): string
    {
        $ascii = function_exists('transliterator_transliterate')
            ? transliterator_transliterate('Any-Latin; Latin-ASCII', $text)
            : iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $ascii = strtolower($ascii === false ? $text : $ascii);

        return trim((string) preg_replace('/[^a-z0-9]+/', $separator, $ascii), $separator);
    }

    /** The plural of an English word, also when it ends a snake_case name. */
    public static function plural(string $word): string
    {
        $cut = strrpos($word, '_');
        $start = $cut === false ? '' : substr($word, 0, $cut + 1);
        $last = $cut === false ? $word : substr($word, $cut + 1);

        return $start.match (true) {
            in_array($last, self::UNCOUNTABLE, true) => $last,
            isset(self::IRREGULAR[$last]) => self::IRREGULAR[$last],
            preg_match('/(?:s|x|z|ch|sh)$/', $last) === 1 => $last.'es',
            preg_match('/[^aeiou]y$/', $last) === 1 => substr($last, 0, -1).'ies',
            default => $last.'s',
        };
    }

    /** Cut at a number of characters, adding an ending only when something was cut. */
    public static function limit(string $text, int $characters, string $end = '…'): string
    {
        return mb_strlen($text) <= $characters ? $text : rtrim(mb_substr($text, 0, $characters)).$end;
    }

    /** Letters and numbers from a secure source, for keys and tokens. */
    public static function random(int $length = 40): string
    {
        $text = '';

        while (strlen($text) < $length) {
            $text .= str_replace(['+', '/', '='], '', base64_encode(random_bytes(max($length, 16))));
        }

        return substr($text, 0, $length);
    }
}
