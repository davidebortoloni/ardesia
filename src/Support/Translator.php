<?php

declare(strict_types=1);

namespace Ardesia\Support;

/**
 * Texts of the application by language, from files such as lang/it.php that
 * return an array. Dots reach nested texts.
 */
final class Translator
{
    /** @var array<string, array<array-key, mixed>> */
    private array $texts = [];

    public function __construct(private readonly string $directory, public readonly string $locale, private readonly string $fallback = 'en')
    {
    }

    /** The same texts in another language, as for the one a user prefers. */
    public function in(string $locale): self
    {
        $translator = new self($this->directory, $locale, $this->fallback);
        $translator->texts = $this->texts;

        return $translator;
    }

    /**
     * The text with its values filled in, or the key itself when it is missing.
     *
     * @param array<string, scalar> $values
     */
    public function get(string $key, array $values = []): string
    {
        return self::fill($this->find($key) ?? $key, $values);
    }

    /**
     * Choose between the forms of a text: "one comment|:count comments", or
     * "no comments|one comment|:count comments".
     *
     * @param array<string, scalar> $values
     */
    public function choose(string $key, int $count, array $values = []): string
    {
        $forms = explode('|', $this->find($key) ?? $key);
        $form = match (true) {
            count($forms) >= 3 => $forms[min(max($count, 0), 2)],
            count($forms) === 2 => $forms[$count === 1 ? 0 : 1],
            default => $forms[0],
        };

        return self::fill($form, ['count' => $count, ...$values]);
    }

    public function find(string $key): ?string
    {
        return $this->lookup($this->locale, $key) ?? $this->lookup($this->fallback, $key);
    }

    /** @param array<string, scalar> $values */
    public static function fill(string $text, array $values): string
    {
        $replace = [];

        foreach ($values as $name => $value) {
            $replace[":{$name}"] = (string) $value;
        }

        return $replace === [] ? $text : strtr($text, $replace);
    }

    private function lookup(string $locale, string $key): ?string
    {
        $value = $this->texts[$locale] ??= $this->load($locale);

        if (is_string($value[$key] ?? null)) {
            return $value[$key];
        }

        foreach (explode('.', $key) as $part) {
            if (! is_array($value) || ! array_key_exists($part, $value)) {
                return null;
            }

            $value = $value[$part];
        }

        return is_string($value) ? $value : null;
    }

    /** @return array<array-key, mixed> */
    private function load(string $locale): array
    {
        $file = "{$this->directory}/{$locale}.php";

        // The language can come from a request: only a real language name becomes a path.
        $texts = preg_match('/^[a-z]{2,3}(?:[_-][A-Za-z]{2,4})?$/D', $locale) === 1 && is_file($file) ? require $file : [];

        return is_array($texts) ? $texts : [];
    }
}
