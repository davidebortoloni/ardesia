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
    /** @param list<string> $options */
    #[Test]
    #[TestWith([[]])]
    #[TestWith([['--login']])]
    public function a_new_application_passes_its_own_tests(array $options): void
    {
        $folder = new TemporaryFolder();
        $root = dirname(__DIR__, 2);
        $app = "{$folder->path}/blog";

        try {
            [$code, $output] = self::execute([PHP_BINARY, "{$root}/bin/ardesia", 'new', $app, '--files', ...$options], $folder->path);
            self::assertSame(0, $code, $output);
            self::assertMatchesRegularExpression('/^APP_KEY=base64:.{44}$/m', (string) file_get_contents("{$app}/.env"));

            // In place of "composer install", which needs the network.
            $folder->write('blog/vendor/autoload.php', <<<PHP
                <?php
                \$loader = require '{$root}/vendor/autoload.php';

                foreach (['App\\\\' => 'app', 'Database\\\\Factories\\\\' => 'database/factories', 'Database\\\\Seeders\\\\' => 'database/seeders', 'Tests\\\\' => 'tests'] as \$prefix => \$path) {
                    \$loader->addPsr4(\$prefix, __DIR__.'/../'.\$path);
                }

                return \$loader;
                PHP);

            foreach ([["{$root}/vendor/bin/phpunit", '-c', $app], ['ardesia', 'migrate'], ['ardesia', 'db:seed'], ['ardesia', 'views:compile'], ['ardesia', 'route:list']] as $command) {
                [$code, $output] = self::execute([PHP_BINARY, ...$command], $app);
                self::assertSame(0, $code, $output);
            }

            [$code, $output] = self::execute([PHP_BINARY, "{$root}/bin/ardesia", 'new', $app, '--files'], $folder->path);
            self::assertSame([1, true], [$code, str_contains($output, 'already exists')]);
        } finally {
            $folder->delete();
        }
    }

    /**
     * @param list<string> $command
     *
     * @return array{int, string}
     */
    private static function execute(array $command, string $folder): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $folder, ['PATH' => (string) getenv('PATH')]);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }
}
