<?php

declare(strict_types=1);

namespace Ardesia\View;

use Closure;
use ReflectionFunction;
use ReflectionParameter;
use TypeError;

/** A template ready to run. Its @props are the parameters of a PHP function. */
final readonly class Template
{
    /** The parameters every template has before its own. */
    private const int OWN = 3;

    /** @var array<string, bool>|null the names of the props and whether they are required; null without @props */
    private ?array $props;

    /** @param Closure(Rendering, Attributes, Html, mixed...): void $write */
    public function __construct(
        public string $name,
        public string $source,
        private string $compiled,
        private string $fingerprint,
        private Closure $write,
    ) {
        $own = array_slice(new ReflectionFunction($write)->getParameters(), self::OWN);
        $this->props = ($own[0] ?? null)?->isVariadic() === true
            ? null
            : array_combine(
                array_map(static fn (ReflectionParameter $prop): string => $prop->name, $own),
                array_map(static fn (ReflectionParameter $prop): bool => ! $prop->isOptional(), $own),
            );
    }

    /** Whether the file is still the one that was compiled. */
    public function isFresh(): bool
    {
        return is_file($this->source) && self::fingerprint((string) file_get_contents($this->source)) === $this->fingerprint;
    }

    public static function fingerprint(string $code): string
    {
        return hash('xxh128', $code);
    }

    /** Without @props a template accepts everything. */
    public function accepts(string $name): bool
    {
        return $this->props === null || isset($this->props[$name]);
    }

    public function hasProps(): bool
    {
        return $this->props !== null;
    }

    /** @param array<array-key, mixed> $data by name */
    public function write(Rendering $view, Attributes $attributes, Html $slot, array $data): void
    {
        foreach ($data as $name => $value) {
            if (is_int($name)) {
                throw new TemplateError("The view [{$this->name}] takes its data by name, as in post: \$post.");
            }

            if (! $this->accepts($name)) {
                throw new TemplateError("The view [{$this->name}] has no prop called \${$name}.");
            }
        }

        foreach ($this->props ?? [] as $name => $isRequired) {
            if ($isRequired && ! array_key_exists($name, $data)) {
                throw new TemplateError("The view [{$this->name}] needs \${$name}.");
            }
        }

        try {
            ($this->write)($view, $attributes, $slot, ...$data);
        } catch (TypeError $error) {
            // Only for the props themselves: other type errors belong to the code that made them.
            if ($error->getFile() === $this->compiled && preg_match('/\{closure:.+}\(\): Argument #\d+ \((\$\w+)\) (must be of type .+), called in/', $error->getMessage(), $match) === 1) {
                throw new TemplateError("The prop {$match[1]} of the view [{$this->name}] {$match[2]}.", previous: $error);
            }

            throw $error;
        }
    }
}
