<?php

declare(strict_types=1);

namespace Ardesia\Routing;

use LogicException;

/**
 * The path of a route, such as /posts/{post:slug}/comments/{comment?}. The
 * last parameter can take the rest of the path, slashes included: /docs/{page*}.
 */
final readonly class RoutePattern
{
    private const string PARAMETER = '/\{(?<name>[A-Za-z_]\w*)(?::(?<key>\w+))?(?<kind>[?*])?\}/';

    /** @param array<string, string|null> $parameters parameter name => model field used to find it */
    private function __construct(
        public string $path,
        public array $parameters,
    ) {
    }

    public static function parse(string $path): self
    {
        preg_match_all(self::PARAMETER, $path, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $parameters = [];

        foreach ($matches as $match) {
            $name = (string) $match['name'];

            if ($match['kind'] === '*' && ! str_ends_with($path, $match[0])) {
                throw new LogicException("In the route [{$path}] only the last parameter can take the rest of the path.");
            }

            if (array_key_exists($name, $parameters)) {
                throw new LogicException("The route [{$path}] uses the parameter [{$name}] twice.");
            }

            $parameters[$name] = $match['key'];
        }

        return new self($path, $parameters);
    }

    public function isStatic(): bool
    {
        return $this->parameters === [];
    }

    /** @param array<string, string> $constraints */
    public function toRegex(array $constraints): string
    {
        $regex = '';

        foreach (array_filter(explode('/', $this->path), static fn (string $segment): bool => $segment !== '') as $segment) {
            $optional = false;
            $parts = preg_split('/(\{[^}]+\})/', $segment, flags: PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
            $compiled = '';

            foreach ($parts as $part) {
                if (preg_match(self::PARAMETER, $part, $match) === 1) {
                    $optional = $optional || ($match['kind'] ?? '') === '?';
                    $compiled .= '('.($constraints[$match['name']] ?? (($match['kind'] ?? '') === '*' ? '.+' : '[^/]+')).')';
                } else {
                    $compiled .= preg_quote($part, '~');
                }
            }

            $regex .= $optional ? "(?:/{$compiled})?" : "/{$compiled}";
        }

        return $regex;
    }

    /** @param array<string, string|int|float> $values */
    public function toPath(array &$values): string
    {
        $path = (string) preg_replace_callback(self::PARAMETER, function (array $match) use (&$values): string {
            $name = $match['name'];

            if (! isset($values[$name])) {
                return ($match['kind'] ?? '') === '?'
                    ? ''
                    : throw new LogicException("The route [{$this->path}] needs the parameter [{$name}].");
            }

            $value = rawurlencode((string) $values[$name]);
            unset($values[$name]);

            return ($match['kind'] ?? '') === '*' ? str_replace('%2F', '/', $value) : $value;
        }, $this->path);

        return rtrim($path, '/') ?: '/';
    }
}
