<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Throwable;

final class ErrorPage
{
    private const string STYLE = <<<'CSS'
        :root{color-scheme:light dark;--ink:#1f2933;--muted:#66727f;--paper:#f6f7f8;--card:#fff;--line:#dde2e7;--mark:#fff1d6}
        @media(prefers-color-scheme:dark){:root{--ink:#e6eaee;--muted:#98a4b0;--paper:#1b2127;--card:#242b32;--line:#36404a;--mark:#4a3b1c}}
        *{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:16px/1.5 system-ui,sans-serif}
        .plain{min-height:100vh;display:grid;place-content:center;text-align:center;padding:2rem}.plain h1{font-size:4rem;margin:0}.plain p{color:var(--muted);margin:0}
        main{max-width:70rem;margin:0 auto;padding:2rem 1rem}h1{font-size:1.5rem;overflow-wrap:anywhere}.muted{color:var(--muted);overflow-wrap:anywhere}
        pre{background:var(--card);border:1px solid var(--line);border-radius:.5rem;padding:1rem 0;overflow-x:auto;font:13px/1.6 ui-monospace,monospace}
        pre span{display:block;padding:0 1rem}pre .hit{background:var(--mark)}.trace{padding:1rem}
        CSS;

    public static function plain(int $status, string $message): string
    {
        return self::page("{$status} {$message}", '<div class="plain"><h1>'.$status.'</h1><p>'.self::escape($message).'</p></div>');
    }

    public static function debug(Throwable $exception, int $status): string
    {
        $blocks = '';

        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            $blocks .= '<p class="muted">'.self::escape($current::class).'</p>'
                .'<h1>'.self::escape($current->getMessage()).'</h1>'
                .'<p class="muted">'.self::escape("{$current->getFile()}:{$current->getLine()}").'</p>'
                .'<pre>'.self::source($current->getFile(), $current->getLine()).'</pre>'
                .'<pre class="trace">'.self::escape($current->getTraceAsString()).'</pre>';
        }

        return self::page("{$status} {$exception->getMessage()}", "<main>{$blocks}</main>");
    }

    private static function source(string $file, int $line): string
    {
        $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) ?: [] : [];
        $html = '';

        foreach (array_slice($lines, max($line - 8, 0), 15, true) as $index => $code) {
            $number = $index + 1;
            $html .= '<span'.($number === $line ? ' class="hit"' : '').'>'.str_pad((string) $number, 5, ' ', STR_PAD_LEFT).'  '.self::escape($code).'</span>';
        }

        return $html;
    }

    private static function page(string $title, string $body): string
    {
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>'.self::escape($title).'</title><style>'.self::STYLE.'</style></head><body>'.$body.'</body></html>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE);
    }
}
