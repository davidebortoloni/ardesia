<?php

declare(strict_types=1);

namespace Ardesia\View;

use LogicException;
use Stringable;

/**
 * What a component received and its @props do not name: usually the id, the
 * class and the other attributes for its main tag.
 */
final readonly class Attributes implements Stringable
{
    /** @param array<string, mixed> $values */
    public function __construct(private array $values = [])
    {
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values;
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return $this->values[$name] ?? $default;
    }

    public function only(string ...$names): self
    {
        return new self(array_intersect_key($this->values, array_flip($names)));
    }

    public function except(string ...$names): self
    {
        return new self(array_diff_key($this->values, array_flip($names)));
    }

    /**
     * Add the values the component wants unless others were given. Classes are put together.
     *
     * @param array<string, mixed> $defaults
     */
    public function merge(array $defaults): self
    {
        $values = [...$defaults, ...$this->values];

        if (isset($defaults['class'], $this->values['class'])) {
            $values['class'] = self::classes([$defaults['class'], $this->values['class']]);
        }

        return new self($values);
    }

    /**
     * The names whose condition is true: ['button', 'is-large' => $large].
     *
     * @param array<array-key, mixed> $classes
     */
    public static function classes(array $classes): string
    {
        $names = [];

        foreach ($classes as $name => $condition) {
            if (is_int($name)) {
                $names[] = is_scalar($condition) || $condition instanceof Stringable ? trim((string) $condition) : '';
            } elseif ($condition) {
                $names[] = $name;
            }
        }

        return implode(' ', array_filter($names, static fn (string $name): bool => $name !== ''));
    }

    public function __toString(): string
    {
        $html = '';

        foreach ($this->values as $name => $value) {
            if ($value === null || $value === false) {
                continue;
            }

            if (preg_match('/^[^\s"\'<>\/=\x00-\x1F]+$/D', $name) !== 1) {
                throw new LogicException("[{$name}] cannot be the name of an attribute.");
            }

            if ($value !== true && ! is_scalar($value) && ! $value instanceof Stringable) {
                throw new LogicException("The attribute [{$name}] got ".get_debug_type($value).', which cannot be written. Name it in the @props of the component to use it there.');
            }

            $html .= $value === true ? " {$name}" : " {$name}=\"".Html::escape((string) $value).'"';
        }

        return ltrim($html);
    }
}
