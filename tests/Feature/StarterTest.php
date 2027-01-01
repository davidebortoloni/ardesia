<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature;

use Ardesia\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Creates an application as a person does, then runs the tests that come with it. */
final class StarterTest extends TestCase
{
    private const string ROOT = __DIR__.'/../..';

    private TemporaryFolder $folder;

    private string $app;

    protected function setUp(): void
    {
        $this->folder = new TemporaryFolder();
        $this->app = "{$this->folder->path}/blog";
    }

    protected function tearDown(): void
    {
        $this->folder->delete();
    }

    /** @param list<string> $options */
    #[Test]
    #[TestWith([[]])]
    #[TestWith([['--login']])]
    public function a_new_application_passes_its_own_tests(array $options): void
    {
        $this->create(...$options);
        self::assertMatchesRegularExpression('/^APP_KEY=base64:.{44}$/m', $this->folder->read('blog/.env'));

        foreach ([[self::ROOT.'/vendor/bin/phpunit', '-c', $this->app], ['ardesia', 'migrate'], ['ardesia', 'db:seed'], ['ardesia', 'views:compile'], ['ardesia', 'route:list']] as $command) {
            $this->assertRuns(...$command);
        }
    }

    #[Test]
    public function a_folder_with_something_in_it_is_left_alone(): void
    {
        $this->folder->write('blog/notes.txt', 'mine');

        [$code, $output] = $this->execute(self::ROOT.'/bin/ardesia', 'new', $this->app, '--files');

        self::assertSame(1, $code);
        self::assertStringContainsString('already exists', $output);
        self::assertSame(["{$this->app}/notes.txt"], $this->folder->files('blog/*'));
    }

    /** The first page of the documentation, followed to the letter. */
    #[Test]
    public function the_blog_of_the_documentation_works(): void
    {
        $page = (string) file_get_contents(self::ROOT.'/docs/first-application.md');
        $this->create('--login');
        preg_match_all('/^```\w+ (\S+)\n(.*?)^```$/ms', $page, $files, PREG_SET_ORDER);
        self::assertCount(8, $files);

        foreach ($files as [, $name, $content]) {
            $this->folder->write("blog/{$name}", $content);
        }

        // The two pieces of routes/web.php: one next to the home page, one where a login is needed.
        self::assertSame(2, preg_match_all('/^```php\n<\?php\n\nuse [^\n]+\n\n(.*?)^```$/ms', $page, $routes));
        $this->folder->write('blog/routes/web.php', strtr($this->folder->read('blog/routes/web.php'), [
            "use App\Controllers\PasswordController;\n" => "use App\Controllers\PasswordController;\nuse App\Controllers\PostController;\n",
            "->name('home');\n" => "->name('home');\n{$routes[1][0]}",
            "->name('account');\n" => "->name('account');\n{$routes[1][1]}",
        ]));

        $this->assertRuns(self::ROOT.'/vendor/bin/phpunit', '-c', $this->app);
        $this->assertRuns(self::ROOT.'/vendor/bin/phpstan', 'analyse', '--memory-limit=1G', '--no-progress', '--error-format=raw');
    }

    private function create(string ...$options): void
    {
        $this->assertRuns(self::ROOT.'/bin/ardesia', 'new', $this->app, '--files', ...$options);
        $root = (string) realpath(self::ROOT);

        // In place of "composer install", which needs the network.
        $this->folder->write('blog/vendor/autoload.php', <<<PHP
            <?php
            \$loader = require '{$root}/vendor/autoload.php';

            foreach (['App\\\\' => 'app', 'Database\\\\Factories\\\\' => 'database/factories', 'Database\\\\Seeders\\\\' => 'database/seeders', 'Tests\\\\' => 'tests'] as \$prefix => \$path) {
                \$loader->addPsr4(\$prefix, __DIR__.'/../'.\$path);
            }

            return \$loader;
            PHP);
    }

    private function assertRuns(string ...$command): void
    {
        [$code, $output] = $this->execute(...$command);
        self::assertSame(0, $code, $output);
    }

    /** @return array{int, string} */
    private function execute(string ...$command): array
    {
        $folder = is_dir($this->app) ? $this->app : $this->folder->path;
        $process = proc_open([PHP_BINARY, ...array_values($command)], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $folder, ['PATH' => (string) getenv('PATH')]);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }
}
