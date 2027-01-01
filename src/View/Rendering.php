<?php

declare(strict_types=1);

namespace Ardesia\View;

use Ardesia\Auth\Auth;
use Ardesia\Auth\Authenticatable;
use Ardesia\Auth\Gate;
use Ardesia\Container\Container;
use Ardesia\Foundation\AppConfig;
use Ardesia\Http\Method;
use Ardesia\Models\Model;
use Ardesia\Routing\RouteBound;
use Ardesia\Routing\UrlGenerator;
use Ardesia\Session\Session;
use Ardesia\Support\Translator;
use BackedEnum;
use LogicException;
use Stringable;
use Throwable;

/** One page while it is being written: the $view of a template. */
final class Rendering
{
    /** @var list<array{name: string, attributes: array<string, mixed>, slots: array<string, Html>}> the components that are open */
    private array $components = [];

    /** @var list<string> the slots and the stacks that are open */
    private array $names = [];

    /** @var array<string, string> */
    private array $stacks = [];

    /** @param bool $withHost for what is read outside of a browser, as a mail */
    public function __construct(private readonly Templates $templates, private readonly Container $scope, private readonly bool $withHost = false)
    {
    }

    /** @param array<array-key, mixed> $data */
    public function write(string $name, array $data, Attributes $attributes = new Attributes(), Html $slot = new Html()): string
    {
        $template = $this->templates->get($name);
        $level = ob_get_level();
        ob_start();

        try {
            $template->write($this, $attributes, $slot, $data);

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            // What was written until now must not reach the browser before the error page.
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $exception;
        }
    }

    /** Another template in this place. It sees only the data it is given. */
    public function include(string $view, mixed ...$data): string
    {
        return trim($this->write($view, $data));
    }

    /**
     * The template in components/ with this name. Values it names in its @props
     * arrive as variables, the others in $attributes.
     *
     * @param array<string, mixed> $values
     * @param array<string, Html> $slots
     */
    public function component(string $name, array $values, array $slots = [], Html $slot = new Html()): string
    {
        $template = $this->templates->get("components.{$name}");
        $props = $slots;
        $attributes = [];

        foreach ($values as $key => $value) {
            $prop = str_contains($key, '-') ? lcfirst(str_replace('-', '', ucwords($key, '-'))) : $key;
            $isProp = preg_match('/^[a-zA-Z_]\w*$/D', $prop) === 1 && $template->accepts($prop);

            if ($isProp) {
                $props[$prop] = $value;
            }

            if (! $isProp || ! $template->hasProps()) {
                $attributes[$key] = $key === 'class' && is_array($value) ? Attributes::classes($value) : $value;
            }
        }

        return trim($this->write("components.{$name}", $props, new Attributes($attributes), $slot));
    }

    /** @param array<string, mixed> $attributes */
    public function open(string $name, array $attributes): void
    {
        $this->components[] = ['name' => $name, 'attributes' => $attributes, 'slots' => []];
        ob_start();
    }

    public function close(): string
    {
        $component = array_pop($this->components) ?? throw new LogicException('No component is open.');

        return $this->component($component['name'], $component['attributes'], $component['slots'], new Html(trim((string) ob_get_clean())));
    }

    public function slot(string $name): void
    {
        $this->names[] = $name;
        ob_start();
    }

    public function endSlot(): void
    {
        $this->components[array_key_last($this->components) ?? 0]['slots'][(string) array_pop($this->names)] = new Html(trim((string) ob_get_clean()));
    }

    /** Keep this part for the place where the layout prints the stack. */
    public function push(string $stack): void
    {
        $this->names[] = $stack;
        ob_start();
    }

    public function endPush(): void
    {
        $name = (string) array_pop($this->names);
        $this->stacks[$name] = ($this->stacks[$name] ?? '').ob_get_clean();
    }

    public function stack(string $name): string
    {
        return $this->stacks[$name] ?? '';
    }

    public function escape(mixed $value): string
    {
        return match (true) {
            is_string($value) => Html::escape($value),
            $value instanceof Html, $value instanceof Attributes => (string) $value,
            default => Html::escape($this->text($value)),
        };
    }

    public function text(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value === null, is_scalar($value), $value instanceof Stringable => (string) $value,
            $value instanceof BackedEnum => (string) $value->value,
            default => throw new TemplateError('A value of type '.get_debug_type($value).' cannot be printed.'),
        };
    }

    /** Data for a script, safe between its tags and in an attribute. */
    public function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    /** @param array<array-key, mixed> $classes */
    public function class(array $classes): string
    {
        return 'class="'.Html::escape(Attributes::classes($classes)).'"';
    }

    /** Forms can only send GET and POST: the field says which method is meant. */
    public function method(string $method): string
    {
        return '<input type="hidden" name="_method" value="'.Method::from(strtoupper($method))->value.'">';
    }

    /** The address of a named route. A model gives its key, or the column the route names. */
    public function route(string $route, string|int|float|RouteBound ...$parameters): string
    {
        /** @var array<string, string|int|float|RouteBound> $parameters */
        return $this->address($this->scope->make(UrlGenerator::class)->route($route, $parameters));
    }

    /** The whole address, with the host, also in a page. */
    public function url(string $path, string|int|float ...$query): string
    {
        /** @var array<string, string|int|float> $query */
        return $this->scope->make(UrlGenerator::class)->to($path, $query);
    }

    public function asset(string $path): string
    {
        return $this->address($this->scope->make(Assets::class)->url($path));
    }

    public function t(string $key, string|int|float|bool ...$values): string
    {
        /** @var array<string, scalar> $values */
        return $this->scope->make(Translator::class)->get($key, $values);
    }

    public function choose(string $key, int $count, string|int|float|bool ...$values): string
    {
        /** @var array<string, scalar> $values */
        return $this->scope->make(Translator::class)->choose($key, $count, $values);
    }

    public function app(): AppConfig
    {
        return $this->scope->make(AppConfig::class);
    }

    public function user(): (Model&Authenticatable)|null
    {
        return $this->scope->make(Auth::class)->user();
    }

    /** @param object|class-string $subject */
    public function can(string $action, object|string $subject, mixed ...$more): bool
    {
        return $this->scope->make(Gate::class)->allows($action, $subject, ...$more);
    }

    /** What was written in a field of the form that came back, or the value it starts from. */
    public function old(string $field, mixed $default = null): mixed
    {
        return $this->session()?->old($field, $default) ?? $default;
    }

    /** @return array<string, list<string>> the errors of the form that came back, by field */
    public function errors(): array
    {
        return $this->session()?->errors() ?? [];
    }

    /** The first error of a field. */
    public function error(string $field): ?string
    {
        return $this->errors()[$field][0] ?? null;
    }

    public function session(): ?Session
    {
        return $this->scope->has(Session::class) ? $this->scope->make(Session::class) : null;
    }

    private function address(string $url): string
    {
        return $this->withHost ? $url : UrlGenerator::withoutHost($url);
    }
}
