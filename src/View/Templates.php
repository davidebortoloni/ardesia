<?php

declare(strict_types=1);

namespace Ardesia\View;

use Closure;
use FilesystemIterator;
use LogicException;
use ParseError;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds the templates and turns them into PHP. The compiled file is named after
 * the content, so a new version of a template never meets the old compiled one.
 */
final class Templates
{
    public const string EXTENSION = '.chalk.php';

    /** @var array<string, Template> */
    private array $loaded = [];

    /**
     * @param list<string> $directories the first ones win
     * @param bool $watch look for changes in the files at every use, for development
     */
    public function __construct(
        private readonly array $directories,
        private readonly string $compiled,
        private readonly bool $watch = false,
        private readonly Compiler $compiler = new Compiler(),
    ) {
    }

    public function exists(string $name): bool
    {
        return isset($this->loaded[$name]) || $this->find($name) !== null;
    }

    public function get(string $name): Template
    {
        $template = $this->loaded[$name] ?? null;

        if ($template !== null && (! $this->watch || $template->isFresh())) {
            return $template;
        }

        return $this->loaded[$name] = $this->load($name, $this->find($name) ?? throw new TemplateError(
            "There is no view [{$name}]: ".strtr($name, '.', '/').self::EXTENSION." is not in {$this->directories[0]}.",
        ));
    }

    /** @return list<string> the names of all the templates */
    public function names(): array
    {
        $names = [];

        foreach ($this->directories as $directory) {
            if (is_dir($directory)) {
                /** @var SplFileInfo $file */
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                    if (str_ends_with($file->getFilename(), self::EXTENSION)) {
                        $path = substr($file->getPathname(), strlen($directory) + 1, -strlen(self::EXTENSION));
                        $names[strtr($path, ['/' => '.', '\\' => '.'])] = true;
                    }
                }
            }
        }

        ksort($names);

        return array_keys($names);
    }

    /** The template a compiled file comes from. Lines are the same in both. */
    public static function sourceOf(string $file): ?string
    {
        $start = is_file($file) ? (string) file_get_contents($file, length: 1024) : '';

        return preg_match(Compiler::ORIGIN, $start, $match) === 1 ? $match[1] : null;
    }

    private function find(string $name): ?string
    {
        // A name never becomes a path outside of the directories.
        if (preg_match('/^[\w-]+(?:\.[\w-]+)*$/D', $name) !== 1) {
            throw new LogicException("[{$name}] cannot be the name of a view: folders are separated by dots, as in posts.show.");
        }

        $path = strtr($name, '.', '/').self::EXTENSION;

        foreach ($this->directories as $directory) {
            if (is_file("{$directory}/{$path}")) {
                return "{$directory}/{$path}";
            }
        }

        return null;
    }

    private function load(string $name, string $source): Template
    {
        $code = (string) file_get_contents($source);
        $file = "{$this->compiled}/{$name}-".hash('xxh128', Compiler::VERSION.$source."\0".$code).'.php';

        if (! is_file($file)) {
            $this->write($file, $this->compiler->compile($code, $source));
        }

        try {
            $write = (static fn (): mixed => require $file)();
        } catch (ParseError $error) {
            throw new TemplateError("{$error->getMessage()} in the view [{$name}]", $source, $error->getLine(), $error);
        }

        return $write instanceof Closure
            ? new Template($name, $source, (string) realpath($file), Template::fingerprint($code), $write)
            : throw new LogicException("The compiled view {$file} is damaged: delete it.");
    }

    /** In one step, because another process may be reading the same file. */
    private function write(string $file, string $code): void
    {
        $folder = dirname($file);
        is_dir($folder) || @mkdir($folder, 0755, true) || is_dir($folder) || throw new LogicException("The folder {$folder} cannot be created.");

        if ($this->watch) {
            array_map(unlink(...), glob(substr($file, 0, -36).str_repeat('[0-9a-f]', 32).'.php') ?: []);
        }

        $temporary = $file.'.'.bin2hex(random_bytes(4));

        if (@file_put_contents($temporary, $code) === false || ! rename($temporary, $file)) {
            throw new LogicException("The compiled view cannot be written in {$folder}.");
        }
    }
}
