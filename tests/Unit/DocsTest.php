<?php

declare(strict_types=1);

namespace Ardesia\Tests\Unit;

use Ardesia\View\Compiler;
use ParseError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/** The documentation must talk about the framework as it is now. */
final class DocsTest extends TestCase
{
    private const string FOLDER = __DIR__.'/../../docs';

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        foreach (glob(self::FOLDER.'/*.md') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    #[DataProvider('pages')]
    public function examples_are_valid(string $file): void
    {
        $page = (string) file_get_contents($file);
        $methods = self::methods();
        preg_match_all('/^```(\w*)[^\n]*\n(.*?)^```$/ms', $page, $examples, PREG_SET_ORDER);

        foreach ($examples as [, $language, $code]) {
            if ($language === 'chalk') {
                $code = new Compiler()->compile($code, $file);
            } elseif ($language !== 'php') {
                continue;
            }

            try {
                $tokens = token_get_all($code, TOKEN_PARSE);
            } catch (ParseError $error) {
                self::fail("{$error->getMessage()}, line {$error->getLine()} of this example:\n{$code}");
            }

            preg_match_all('/\b(Ardesia(?:\\\\\w+)+)(?![\w\\\\])/', $code, $classes);

            foreach ($classes[1] as $class) {
                self::assertTrue(class_exists($class) || interface_exists($class) || trait_exists($class), "{$class} does not exist.");
            }

            preg_match_all('/function (\w+)\(/', $code, $own);
            $code = implode('', array_map(static fn (array|string $token): string => match (true) {
                is_string($token) => $token,
                in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML], true) => ' ',
                default => $token[1],
            }, $tokens));
            preg_match_all('/(?:->|::)(\w+)\(/', $code, $calls);
            self::assertSame([], array_values(array_diff($calls[1], $methods, $own[1])), "These methods do not exist, in:\n{$code}");
        }

        self::assertDoesNotMatchRegularExpression('/[—–]/u', $page);
    }

    #[Test]
    #[DataProvider('pages')]
    public function links_lead_somewhere(string $file): void
    {
        self::assertStringStartsWith('# ', (string) file_get_contents($file));
        preg_match_all('/\]\((?!https?:)([^)#]*)(?:#([\w-]+))?\)/', (string) file_get_contents($file), $links, PREG_SET_ORDER);

        foreach ($links as $link) {
            $target = $link[1] === '' ? $file : self::FOLDER."/{$link[1]}";
            self::assertFileExists($target);
            preg_match_all('/^#+ (.+)$/m', (string) file_get_contents($target), $titles);
            $anchors = array_map(static fn (string $title): string => str_replace(' ', '-', (string) preg_replace('/[^\w -]/', '', strtolower($title))), $titles[1]);
            isset($link[2]) ? self::assertContains($link[2], $anchors) : $this->addToAssertionCount(1);
        }
    }

    #[Test]
    public function every_page_is_in_the_list(): void
    {
        $list = (string) file_get_contents(self::FOLDER.'/README.md');

        foreach (self::pages() as $name => $page) {
            $name === 'README.md' ? $this->addToAssertionCount(1) : self::assertStringContainsString("({$name})", $list);
        }
    }

    /** @return list<string> the public and protected methods of the framework */
    private static function methods(): array
    {
        static $methods = ['format', 'getMessage'];

        if (count($methods) > 2) {
            return $methods;
        }

        $source = (string) realpath(__DIR__.'/../../src');

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $class = 'Ardesia\\'.strtr(substr($file->getPathname(), strlen($source) + 1, -4), '/', '\\');

            if ($file->getBasename() === ucfirst($file->getBasename()) && (class_exists($class) || interface_exists($class) || trait_exists($class))) {
                foreach (new ReflectionClass($class)->getMethods(~\ReflectionMethod::IS_PRIVATE) as $method) {
                    $methods[] = $method->name;
                }
            }
        }

        return $methods;
    }
}
