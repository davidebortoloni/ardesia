<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Ardesia\Http\Request;
use Ardesia\View\Templates;
use Throwable;

/**
 * The pages for when something goes wrong: one sentence for visitors, the code
 * and the stack for who is developing. They depend on nothing that can fail.
 */
final class ErrorPage
{
    private const string STYLE = <<<'CSS'
        :root{color-scheme:light dark;--page:#f4f3ee;--ink:#2b3640;--dust:#55636f;--line:#dadbd4;--board:#2b3640;--hit:#3d4b57;--error:#b3261e}
        @media(prefers-color-scheme:dark){:root{--page:#1b232a;--ink:#f4f3ee;--dust:#a9b5be;--line:#35414b;--board:#242e36;--hit:#394652;--error:#f2a7a0}}
        *{box-sizing:border-box}body{margin:0;background:var(--page);color:var(--ink);font:17px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif}
        .plain{min-height:100vh;display:grid;place-content:center;padding:24px;text-align:center}.plain h1{margin:0;font-size:clamp(64px,14vw,120px);line-height:1;letter-spacing:-.03em}.plain p{margin:12px 0 0;color:var(--dust);font-size:20px}
        main{max-width:1080px;margin:0 auto;padding:40px 20px 80px}h1{margin:8px 0 12px;font-size:clamp(24px,3.4vw,34px);line-height:1.2;overflow-wrap:anywhere}h2{margin:48px 0 0;font-size:20px}
        p{margin:0;overflow-wrap:anywhere}.class{color:var(--error);font-weight:600}.where{color:var(--dust)}code,pre{font-family:"JetBrains Mono",ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-variant-ligatures:none}code{font-size:.9em}
        pre{margin:20px 0 0;padding:16px 0;border-radius:12px;background:var(--board);color:#f4f3ee;font-size:13.5px;line-height:1.65;overflow-x:auto}pre span{display:block;width:max-content;min-width:100%;padding:0 20px}pre .hit{background:var(--hit);box-shadow:inset 4px 0 #f2cf6e}
        pre b{display:inline-block;width:5ch;margin-right:2ch;color:#9fadb7;font-weight:400;text-align:right;user-select:none}i{font-style:normal}.k{color:#f2cf6e}.v,.s{color:#a9d18e}.t{color:#9ccbe8}.n{color:#c9b8ec}.c{color:#9fadb7;font-style:italic}
        ol{margin:16px 0 0;padding:0;list-style:none;border-top:1px solid var(--line)}li{border-bottom:1px solid var(--line)}summary,.frame{padding:10px 0;overflow-wrap:anywhere}summary{cursor:pointer}details pre{margin:0 0 16px}.far{color:var(--dust)}
        CSS;

    public static function plain(int $status, string $message): string
    {
        return self::page("{$status} {$message}", '<div class="plain"><h1>'.$status.'</h1><p>'.self::escape($message).'</p></div>');
    }

    public static function debug(Throwable $exception, int $status, ?Request $request = null, string $base = ''): string
    {
        $blocks = '';

        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            $file = Templates::sourceOf($current->getFile()) ?? $current->getFile();
            $blocks .= ($blocks === '' ? '' : '<h2>Caused by</h2>')
                .'<p class="class">'.self::escape($current::class).'</p>'
                .'<h1>'.self::escape($current->getMessage()).'</h1>'
                .'<p class="where"><code>'.self::escape(self::short($file, $base).':'.$current->getLine()).'</code></p>'
                .self::excerpt($file, $current->getLine())
                .'<ol>'.implode('', array_map(static fn (array $frame): string => self::frame($frame, $base), $current->getTrace())).'</ol>';
        }

        // The address but not the headers, the cookies or the form: they can hold secrets, and pages like this get shared.
        $address = $request === null ? '' : '<p class="where">'.self::escape("{$request->method->value} {$request->path}").'</p>';

        return self::page("{$status} {$exception->getMessage()}", "<main>{$address}{$blocks}</main>");
    }

    /** @param array{function: string, line?: int, file?: string, class?: string, type?: string, args?: list<mixed>, object?: object} $frame */
    private static function frame(array $frame, string $base): string
    {
        $call = ($frame['class'] ?? '').($frame['type'] ?? '').$frame['function'].'()';

        if (! isset($frame['file'], $frame['line'])) {
            return '<li class="frame far"><code>'.self::escape($call).'</code></li>';
        }

        $file = Templates::sourceOf($frame['file']) ?? $frame['file'];
        $short = self::short($file, $base);
        // The code of the application is what one looks for. The rest stays readable but quiet.
        $isFar = $short === $file || str_starts_with($short, 'vendor/');

        return '<li><details><summary'.($isFar ? ' class="far"' : '').'><code>'.self::escape("{$short}:{$frame['line']}").'</code> '.self::escape($call).'</summary>'
            .self::excerpt($file, $frame['line']).'</details></li>';
    }

    private static function excerpt(string $file, int $line): string
    {
        if (! is_file($file) || ! is_readable($file)) {
            return '';
        }

        $html = '';

        foreach (array_slice(self::highlight((string) file_get_contents($file)), max($line - 8, 0), 15, true) as $index => $code) {
            $number = $index + 1;
            $html .= '<span'.($number === $line ? ' class="hit"' : '')."><b>{$number}</b>{$code}</span>";
        }

        return "<pre>{$html}</pre>";
    }

    /** @return list<string> the lines of the code, as HTML */
    private static function highlight(string $code): array
    {
        $html = '';

        foreach (token_get_all($code) as $token) {
            [$type, $text] = is_array($token) ? [$token[0], $token[1]] : [null, $token];
            $class = match ($type) {
                T_VARIABLE => 'v',
                T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE => 's',
                T_LNUMBER, T_DNUMBER => 'n',
                T_COMMENT, T_DOC_COMMENT => 'c',
                T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED => 't',
                T_STRING => ctype_upper($text[0]) ? 't' : null,
                null, T_WHITESPACE, T_INLINE_HTML => null,
                default => ctype_alpha($text[0]) ? 'k' : null,
            };
            // A tag cannot cross a line, because every line has its own.
            $lines = array_map(static fn (string $part): string => $class === null || $part === '' ? self::escape($part) : "<i class=\"{$class}\">".self::escape($part).'</i>', explode("\n", $text));
            $html .= implode("\n", $lines);
        }

        return explode("\n", $html);
    }

    private static function short(string $file, string $base): string
    {
        return $base !== '' && str_starts_with($file, "{$base}/") ? substr($file, strlen($base) + 1) : $file;
    }

    private static function page(string $title, string $body): string
    {
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            .'<title>'.self::escape($title).'</title><style>'.self::STYLE.'</style></head><body>'.$body.'</body></html>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE);
    }
}
