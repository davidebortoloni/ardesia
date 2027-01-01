<?php

declare(strict_types=1);

namespace Ardesia\View;

/**
 * Turns a template into a PHP file that returns a function. What comes out has
 * the same lines as what goes in, so an error shows the line of the template.
 */
final class Compiler
{
    /** Part of the name of every compiled file: a new number compiles everything again. */
    public const string VERSION = '1';

    /** How a compiled file says which template it comes from. */
    public const string ORIGIN = '#^<\?php declare\(strict_types=1\); /\* from (.+?) \*/#';

    /** Blocks that become an if: how they start, with the arguments in the place of %s. */
    private const array CONDITIONS = [
        'if' => '%s',
        'unless' => '! (%s)',
        'isset' => 'isset(%s)',
        'empty' => 'empty(%s)',
        'can' => '$view->can(%s)',
        'cannot' => '! $view->can(%s)',
        'error' => '($message = $view->error(%s)) !== null',
        'auth' => '$view->user() !== null',
        'guest' => '$view->user() === null',
    ];

    private const array LOOPS = ['foreach', 'forelse', 'for', 'while'];

    /** Directives that print the result of a method of $view: escaped, or as it is when it is already markup. */
    private const array PRINTERS = [
        'route' => 'escape', 'url' => 'escape', 'asset' => 'escape', 'old' => 'escape', 't' => 'escape', 'choose' => 'escape',
        'include' => null, 'stack' => null, 'json' => null, 'class' => null, 'method' => null,
    ];

    /** Attributes of HTML that are either there or not. */
    private const array FLAGS = ['checked', 'selected', 'disabled', 'readonly', 'required'];

    private const array OTHERS = ['else', 'elseif', 'continue', 'break', 'push', 'endpush', 'php', 'props', 'use'];

    private const string TEXT = '\'(?:\\\\.|[^\'\\\\])*+\'|"(?:\\\\.|[^"\\\\])*+"';

    private const string ECHO = '\{\{((?:'.self::TEXT.'|(?!\}\}).)*+)\}\}';

    private const string PARENTHESES = '(\((?:[^()\'"]++|'.self::TEXT.'|(?-1))*+\))';

    private string $source;

    /** @var list<array{kind: string, line: int, name: string}> what is open at this point */
    private array $blocks;

    private ?string $props;

    /** @var list<string> */
    private array $uses;

    private bool $usesLoop;

    public function compile(string $template, string $source): string
    {
        $template = str_replace("\r\n", "\n", $template);
        $this->source = $source;
        $this->blocks = $this->uses = [];
        $this->props = null;
        $this->usesLoop = str_contains($template, '$loop');
        $body = '';
        $end = 0;
        $line = 1;
        preg_match_all($this->tokens(), $template, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as $match) {
            [$token, $start] = [(string) $match[0][0], $match[0][1]];
            $body .= substr($template, $end, $start - $end);
            $line += substr_count($template, "\n", $end, $start - $end);
            $end = $start + strlen($token);
            $code = $this->token(array_filter(array_map(static fn (array $group): ?string => $group[0], $match), is_string(...)), $line);
            $missing = substr_count($token, "\n") - substr_count($code, "\n");

            // PHP drops the line break after a closing tag. That is right only for a directive with a line of its own.
            if (($template[$end] ?? '') === "\n" && str_ends_with($code, ' ?>')) {
                $code = match (true) {
                    str_starts_with($code, '<?=') => substr($code, 0, -3).', "\n" ?>',
                    isset($match['php'][0]) || self::startsLine($template, $start) => $code,
                    default => substr($code, 0, -3).' echo "\n"; ?>',
                };
            }

            $body .= $missing > 0 ? substr_replace($code, str_repeat("\n", $missing).'?>', -2) : $code;
            $line += substr_count($token, "\n");
        }

        if ($this->blocks !== []) {
            $open = array_last($this->blocks);

            throw $this->error("{$open['name']} is never closed", $open['line']);
        }

        return $this->header().$body.substr($template, $end).'<?php };'."\n";
    }

    private static function startsLine(string $template, int $start): bool
    {
        $line = strrpos(substr($template, 0, $start), "\n");

        return trim(substr($template, $line === false ? 0 : $line, $start - (int) $line)) === '';
    }

    private function header(): string
    {
        $props = $this->props ?? 'mixed ...$data';
        $uses = implode('', array_map(static fn (string $class): string => "use {$class}; ", $this->uses));

        return '<?php declare(strict_types=1); /* from '.str_replace('*/', '* /', $this->source).' */ '
            .'use Ardesia\View\{Attributes, Html, Loop, Rendering}; '.$uses
            ."return static function (Rendering \$view, Attributes \$attributes, Html \$slot, {$props}): void { "
            .($this->props === null ? 'extract($data, EXTR_SKIP); ' : '').'?>';
    }

    private function tokens(): string
    {
        $directives = [
            ...array_keys(self::CONDITIONS), ...array_map(self::end(...), array_keys(self::CONDITIONS)),
            ...self::LOOPS, ...array_map(self::end(...), self::LOOPS),
            ...array_keys(self::PRINTERS), ...self::FLAGS, ...self::OTHERS,
        ];

        return '~\{\{--(?<comment>.*?)--\}\}'
            .'|@verbatim\b(?<verbatim>.*?)@endverbatim\b'
            .'|@php\b(?![ \t]*\()(?<php>.*?)@endphp\b'
            .'|@(?<literal>\{\{.*?\}\}|\{!!.*?!!\})'
            .'|\{!!(?<raw>(?:'.self::TEXT.'|(?!!!\}).)*+)!!\}'
            .'|(?<echo>'.self::ECHO.')'
            .'|</x-(?<close>[\w.:-]+)\s*>'
            .'|<x-(?<open>[a-z][\w.:-]*)(?<attributes>(?:'.self::TEXT.'|'.self::ECHO.'|[^>\'"])*?)(?<self>/?)>'
            .'|@(?<at>@)(?=[a-zA-Z])'
            .'|(?<![\w@])@(?<directive>'.implode('|', $directives).')\b(?<arguments>[ \t]*'.self::PARENTHESES.')?'
            .'|<(?<tag>\?)~s';
    }

    /** @param array<array-key, string> $token only the groups that matched */
    private function token(array $token, int $line): string
    {
        return match (true) {
            isset($token['comment']) => '<?php ?>',
            isset($token['verbatim']) => self::literal($token['verbatim']),
            isset($token['literal']) => self::literal($token['literal']),
            isset($token['php']) => "<?php {$token['php']} ?>",
            isset($token['raw']) => self::output(trim($token['raw'])),
            isset($token['echo']) => self::output('$view->escape('.trim(substr($token['echo'], 2, -2)).')'),
            isset($token['close']) => $this->closeTag($token['close'], $line),
            isset($token['open']) => $this->openTag($token['open'], $token['attributes'] ?? '', ($token['self'] ?? '') === '/', $line),
            isset($token['at']) => '@',
            isset($token['directive']) => $this->directive($token['directive'], isset($token['arguments']) ? substr(trim($token['arguments']), 1, -1) : null, $line),
            default => self::literal('<?'),
        };
    }

    private function directive(string $name, ?string $arguments, int $line): string
    {
        if ($name === 'empty' && $arguments === null) {
            return $this->otherwise($line);
        }

        $takesNone = in_array($name, ['auth', 'guest', 'else', 'endpush'], true) || str_starts_with($name, 'end');

        if ($arguments === null && ! $takesNone && ! in_array($name, ['continue', 'break'], true)) {
            throw $this->error("@{$name} needs its arguments in parentheses. To write it as a text, double the @", $line);
        }

        // The parentheses after a directive without arguments are text.
        $text = $takesNone && $arguments !== null ? "({$arguments})" : '';
        $arguments ??= '';

        return match (true) {
            isset(self::CONDITIONS[$name]) => $this->open($name, $line, 'if ('.sprintf(self::CONDITIONS[$name], $arguments).'):'),
            in_array($name, self::LOOPS, true) => $this->loop($name, $arguments, $line),
            array_key_exists($name, self::PRINTERS) => self::output(self::PRINTERS[$name] === null ? "\$view->{$name}({$arguments})" : "\$view->escape(\$view->{$name}({$arguments}))"),
            in_array($name, self::FLAGS, true) => self::output("({$arguments}) ? '{$name}' : ''"),
            default => match ($name) {
                'else' => $this->branch('else:', $line),
                'elseif' => $this->branch("elseif ({$arguments}):", $line),
                'continue', 'break' => $this->jump($name, $arguments, $line),
                'push' => $this->open('push', $line, "\$view->push({$arguments});"),
                'php' => "<?php {$arguments}; ?>",
                'props' => $this->signature($arguments, $line),
                'use' => $this->import($arguments),
                default => $this->close(substr($name, 3), $line),
            },
        }.$text;
    }

    private static function end(string $name): string
    {
        return "end{$name}";
    }

    /** Start a block and remember it. */
    private function open(string $kind, int $line, string $code, ?string $name = null): string
    {
        $this->blocks[] = ['kind' => $kind, 'line' => $line, 'name' => $name ?? "@{$kind}"];

        return "<?php {$code} ?>";
    }

    /** End the last block, which must be of this kind. */
    private function close(string $kind, int $line): string
    {
        $open = array_last($this->blocks);

        // A @forelse without @empty is a loop like the others.
        if ($open === null || ($open['kind'] !== $kind && ! ($open['kind'] === 'otherwise' && $kind === 'forelse'))) {
            throw $this->error("@end{$kind} closes nothing".($open === null ? '' : ": {$open['name']} of line {$open['line']} is still open"), $line);
        }

        array_pop($this->blocks);
        $code = match (true) {
            $open['kind'] === 'otherwise', isset(self::CONDITIONS[$kind]) => 'endif;',
            $kind === 'push' => '$view->endPush();',
            $kind === 'foreach', $kind === 'forelse' => 'endforeach;'.$this->leaveLoop(),
            default => "end{$kind};",
        };

        return "<?php {$code} ?>";
    }

    private function branch(string $code, int $line): string
    {
        $open = array_last($this->blocks);

        if ($open === null || ! isset(self::CONDITIONS[$open['kind']])) {
            throw $this->error('@'.strtok($code, ' :').' is not inside a condition', $line);
        }

        return "<?php {$code} ?>";
    }

    private function loop(string $kind, string $arguments, int $line): string
    {
        if ($kind === 'for' || $kind === 'while') {
            return $this->open($kind, $line, "{$kind} ({$arguments}):");
        }

        if (preg_match('/^(.+)\s+as\s+(.+)$/s', trim($arguments), $match) !== 1) {
            throw $this->error("@{$kind} is written as @{$kind} (\$posts as \$post)", $line);
        }

        $empty = $kind === 'forelse' ? '$isEmpty'.count($this->blocks) : null;
        $code = ($empty === null ? '' : "{$empty} = true; ")
            .($this->usesLoop ? "\$loop = new Loop({$match[1]}, \$loop ?? null); foreach (\$loop->items as {$match[2]}): \$loop->next();" : "foreach ({$match[1]} as {$match[2]}):")
            .($empty === null ? '' : " {$empty} = false;");

        return $this->open($kind, $line, $code);
    }

    /** The @empty of a @forelse. */
    private function otherwise(int $line): string
    {
        $open = array_last($this->blocks);

        if ($open === null || $open['kind'] !== 'forelse') {
            throw $this->error('@empty without arguments belongs in a @forelse', $line);
        }

        array_pop($this->blocks);
        $empty = '$isEmpty'.count($this->blocks);

        return $this->open('otherwise', $open['line'], 'endforeach;'.$this->leaveLoop()." if ({$empty}):", '@forelse');
    }

    private function leaveLoop(): string
    {
        return $this->usesLoop ? ' $loop = $loop->parent;' : '';
    }

    private function jump(string $name, string $condition, int $line): string
    {
        if (! array_any($this->blocks, static fn (array $block): bool => in_array($block['kind'], self::LOOPS, true))) {
            throw $this->error("@{$name} is not inside a loop", $line);
        }

        return trim($condition) === '' ? "<?php {$name}; ?>" : "<?php if ({$condition}) { {$name}; } ?>";
    }

    /** The props become the parameters of the function, which is on the first line of the compiled file. */
    private function signature(string $parameters, int $line): string
    {
        if ($this->props !== null) {
            throw $this->error('@props can be written only once', $line);
        }

        $code = '';

        foreach (token_get_all("<?php {$parameters}") as $token) {
            $code .= match (is_array($token) ? $token[0] : null) {
                T_OPEN_TAG, T_COMMENT, T_DOC_COMMENT => '',
                T_WHITESPACE => ' ',
                default => is_array($token) ? $token[1] : $token,
            };
        }

        $this->props = trim($code, " ,\n");

        return '<?php ?>';
    }

    private function import(string $class): string
    {
        $this->uses[] = trim($class, " \n'\"\\");

        return '<?php ?>';
    }

    private function openTag(string $name, string $attributes, bool $closesItself, int $line): string
    {
        if (str_starts_with($name, 'slot:')) {
            if (! array_any($this->blocks, static fn (array $block): bool => $block['kind'] === 'component')) {
                throw $this->error("<x-{$name}> is not inside a component", $line);
            }

            return $this->open('slot', $line, '$view->slot('.self::text(substr($name, 5)).');', "<x-{$name}>");
        }

        $values = $this->attributes($attributes, $name, $line);

        return $closesItself
            ? self::output('$view->component('.self::text($name).", {$values})")
            : $this->open('component', $line, '$view->open('.self::text($name).", {$values});", "<x-{$name}>");
    }

    private function closeTag(string $name, int $line): string
    {
        $open = array_pop($this->blocks);
        $isSlot = $name === 'slot' || str_starts_with($name, 'slot:');

        if ($open === null || ($open['name'] !== "<x-{$name}>" && ! ($name === 'slot' && $open['kind'] === 'slot'))) {
            throw $this->error("</x-{$name}> closes nothing".($open === null ? '' : ": {$open['name']} of line {$open['line']} is still open"), $line);
        }

        return $isSlot ? '<?php $view->endSlot(); ?>' : self::output('$view->close()');
    }

    /** The attributes of a component, as the code of a PHP array. */
    private function attributes(string $html, string $component, int $line): string
    {
        $code = [];
        $at = 0;
        $value = '(?:"(?<double>[^"]*)"|\'(?<single>[^\']*)\')';

        while (trim(substr($html, $at)) !== '') {
            $found = preg_match('~\G\s*(?:'.self::ECHO.'|:\$(?<same>\w+)|(?<!:):(?<dynamic>[\w.-]+)='.$value.'|(?<name>::?[\w.-]+|[@\w][\w.:@-]*)(?<given>=(?:"(?<double2>[^"]*)"|\'(?<single2>[^\']*)\'))?)~s', $html, $match, PREG_UNMATCHED_AS_NULL, $at);

            if ($found !== 1) {
                throw $this->error("The attributes of <x-{$component}> cannot be read near [".trim(substr($html, $at, 30)).']', $line);
            }

            $at += strlen((string) $match[0]);
            $code[] = match (true) {
                isset($match[1]) => '...('.trim($match[1]).')->all()',
                isset($match['same']) => self::text($match['same'])." => \${$match['same']}",
                isset($match['dynamic']) => self::text($match['dynamic']).' => '.trim($match['double'] ?? $match['single'] ?? ''),
                // Two colons are for the libraries of the browser that use one.
                isset($match['given']) => self::text(str_starts_with((string) $match['name'], '::') ? substr((string) $match['name'], 1) : (string) $match['name'])
                    .' => '.$this->interpolate($match['double2'] ?? $match['single2'] ?? ''),
                default => self::text((string) $match['name']).' => true',
            };
        }

        return '['.implode(', ', $code).']';
    }

    /** The value of an attribute, which can contain {{ }} and directives that print. */
    private function interpolate(string $value): string
    {
        $printers = implode('|', array_keys(array_filter(self::PRINTERS)));
        $code = [];
        $end = 0;
        preg_match_all('~'.self::ECHO.'|(?<![\w@])@(?<directive>'.$printers.')(?<arguments>'.self::PARENTHESES.')~s', $value, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as $match) {
            $code[] = self::text(self::decode(substr($value, $end, $match[0][1] - $end)));
            $code[] = '$view->text('.(isset($match['directive'][0]) ? "\$view->{$match['directive'][0]}{$match['arguments'][0]}" : trim((string) $match[1][0])).')';
            $end = $match[0][1] + strlen((string) $match[0][0]);
        }

        $code[] = self::text(self::decode(substr($value, $end)));

        return implode('.', count($code) > 1 ? array_filter($code, static fn (string $part): bool => $part !== "''") : $code);
    }

    /** The component escapes its values when it prints them, so they arrive as plain text. */
    private static function decode(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5);
    }

    private static function output(string $expression): string
    {
        return "<?= {$expression} ?>";
    }

    private static function literal(string $text): string
    {
        return str_replace('<?', "<<?= '?' ?>", $text);
    }

    private static function text(string $text): string
    {
        return var_export($text, true);
    }

    private function error(string $message, int $line): TemplateError
    {
        return new TemplateError("{$message}.", $this->source, $line);
    }
}
