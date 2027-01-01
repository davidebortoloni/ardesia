<?php

declare(strict_types=1);

namespace Ardesia\Console;

/**
 * Writes to the terminal and asks questions.
 */
class Output
{
    private const array COLORS = ['green' => '32', 'red' => '31', 'yellow' => '33', 'blue' => '34', 'gray' => '90', 'bold' => '1'];

    private readonly bool $hasColors;

    /**
     * @param resource $output
     * @param resource $input
     */
    public function __construct(private $output = STDOUT, private $input = STDIN, ?bool $colors = null)
    {
        $this->hasColors = $colors ?? (getenv('NO_COLOR') === false && stream_isatty($output));
    }

    public function write(string $text): void
    {
        fwrite($this->output, $text);
    }

    public function line(string $text = ''): void
    {
        $this->write($text.PHP_EOL);
    }

    public function success(string $text): void
    {
        $this->line($this->color('green', '✔').' '.$text);
    }

    public function warning(string $text): void
    {
        $this->line($this->color('yellow', '!').' '.$text);
    }

    public function error(string $text): void
    {
        $this->line($this->color('red', '✘').' '.$text);
    }

    /** @param 'green'|'red'|'yellow'|'blue'|'gray'|'bold' $color */
    public function color(string $color, string $text): string
    {
        return $this->hasColors ? "\e[".self::COLORS[$color]."m{$text}\e[0m" : $text;
    }

    /**
     * @param list<string> $headers
     * @param iterable<list<scalar|null>> $rows
     */
    public function table(array $headers, iterable $rows): void
    {
        $lines = [$headers];

        foreach ($rows as $row) {
            $lines[] = array_map(strval(...), $row);
        }

        $widths = [];

        foreach ($lines as $line) {
            foreach ($line as $column => $text) {
                $widths[$column] = max($widths[$column] ?? 0, mb_strwidth($text));
            }
        }

        foreach ($lines as $number => $line) {
            $cells = [];

            foreach ($line as $column => $text) {
                $cells[] = $text.str_repeat(' ', $widths[$column] - mb_strwidth($text));
            }

            $text = rtrim(implode('  ', $cells));
            $this->line($number === 0 ? $this->color('gray', $text) : $text);
        }
    }

    public function ask(string $question, ?string $default = null): string
    {
        $this->write($question.($default === null ? ' ' : " [{$default}] "));
        $answer = trim((string) fgets($this->input));

        return $answer === '' ? (string) $default : $answer;
    }

    /** False when nobody can answer, as in a script. */
    public function confirm(string $question): bool
    {
        return in_array(strtolower($this->ask("{$question} (yes/no)", 'no')), ['y', 'yes'], true);
    }
}
