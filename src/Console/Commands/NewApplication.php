<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Argument;
use Ardesia\Console\Command;
use Ardesia\Console\ConsoleException;
use Ardesia\Console\Option;
use Ardesia\Console\Output;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

#[Command('new', 'Create an application')]
final readonly class NewApplication
{
    public function __construct(private Output $output)
    {
    }

    public function __invoke(
        #[Argument('The folder to create')] string $folder,
        #[Option('Add the pages to sign up, log in and choose a new password')] bool $login = false,
        #[Option('Only write the files, without running Composer')] bool $files = false,
    ): int {
        if (file_exists($folder) && (! is_dir($folder) || count(scandir($folder) ?: []) > 2)) {
            throw new ConsoleException("{$folder} already exists and is not empty.");
        }

        $starter = dirname(__DIR__, 3).'/starter';
        self::copy("{$starter}/app", $folder);

        if ($login) {
            self::copy("{$starter}/login", $folder);
        }

        $environment = (string) file_get_contents("{$folder}/.env.example");
        file_put_contents("{$folder}/.env", str_replace("APP_KEY=\n", 'APP_KEY=base64:'.base64_encode(random_bytes(32))."\n", $environment));
        $this->output->success("Created {$folder}");

        if (! $files && ! $this->run($folder, ...[...self::composer(), 'install', '--no-interaction'])) {
            $this->output->warning('Composer did not finish. Run "composer install" in the folder, then "php ardesia migrate".');

            return 1;
        }

        if (! $files) {
            $this->run($folder, PHP_BINARY, 'ardesia', 'migrate');
        }

        $this->output->line();
        $this->output->line("    cd {$folder}");

        if ($files) {
            $this->output->line('    composer install');
            $this->output->line('    php ardesia migrate');
        }

        $this->output->line('    php ardesia serve');

        return 0;
    }

    private static function copy(string $from, string $to): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $name = substr($file->getPathname(), strlen($from) + 1);

            // What somebody installed to work on the starter itself is not part of it.
            if (preg_match('#^(?:vendor|\.cache)/|^(?:\.env|composer\.lock)$#', strtr($name, '\\', '/')) === 1) {
                continue;
            }

            $target = "{$to}/{$name}";
            is_dir(dirname($target)) || mkdir(dirname($target), 0755, true);
            copy($file->getPathname(), $target);
            chmod($target, $file->getPerms() & 0777);
        }
    }

    /**
     * Composer with the PHP that is running now: on a computer with more than
     * one, its first line may choose an older version.
     *
     * @return non-empty-list<string>
     */
    private static function composer(): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return ['composer.bat'];
        }

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $folder) {
            $file = "{$folder}/composer";

            if (is_file($file) && preg_match('/^#!.*php/', (string) file_get_contents($file, length: 64)) === 1) {
                return [PHP_BINARY, $file];
            }
        }

        return ['composer'];
    }

    private function run(string $folder, string ...$command): bool
    {
        $process = @proc_open(array_values($command), [STDIN, STDOUT, STDERR], $pipes, $folder);

        return $process !== false && proc_close($process) === 0;
    }
}
