<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Console;

use Ardesia\Config\Env;
use Ardesia\Console\Argument;
use Ardesia\Console\Command;
use Ardesia\Console\Option;
use Ardesia\Console\Output;
use Ardesia\Foundation\Application;
use Ardesia\Foundation\Paths;
use Ardesia\Foundation\Version;
use Ardesia\Log\LogConfig;
use Ardesia\Routing\Router;
use Ardesia\Support\Clock;
use Ardesia\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ConsoleTest extends TestCase
{
    private TemporaryFolder $folder;

    protected function setUp(): void
    {
        $this->folder = new TemporaryFolder();
    }

    protected function tearDown(): void
    {
        Clock::unfreeze();
        $this->folder->delete();
    }

    /**
     * @param array<string, string> $env
     *
     * @return array{int, string} the exit code and what was written
     */
    private function execute(string $line, string $answers = '', array $env = []): array
    {
        $app = Application::configure($this->folder->path)
            ->env(new Env(['DB_DATABASE' => $this->folder->path.'/test.sqlite', 'APP_ENV' => 'local', ...$env]))
            ->config(new LogConfig('php://memory'))
            ->routes(fn (Router $route) => $route->get('/posts/{id}', [self::class, 'execute'])->name('posts.show') && false)
            ->commands(Greet::class, Total::class)
            ->create();
        $output = fopen('php://memory', 'w+');
        $input = fopen('php://memory', 'w+');
        fwrite($input, $answers);
        rewind($input);
        $code = $app->console($line === '' ? [] : explode(' ', $line), new Output($output, $input, false));
        rewind($output);

        return [$code, (string) stream_get_contents($output)];
    }

    #[Test]
    #[TestWith(['greet Anna', "Hello Anna\n"])]
    #[TestWith(['greet Anna --times=2', "Hello Anna\nHello Anna\n"])]
    #[TestWith(['greet --times 2 -l Anna', "HELLO ANNA\nHELLO ANNA\n"])]
    #[TestWith(['greet -- --odd', "Hello --odd\n"])]
    #[TestWith(['total 1 2.5 3', "6.5\n"])]
    public function parameters_come_from_the_command_line(string $line, string $expected): void
    {
        self::assertSame([0, $expected], $this->execute($line));
    }

    #[Test]
    #[TestWith(['greet', 'The name is missing'])]
    #[TestWith(['greet Anna --times=many', 'a whole number is expected'])]
    #[TestWith(['greet Anna --wrong', 'no option --wrong'])]
    #[TestWith(['greet Anna Bruno', 'Too many arguments'])]
    #[TestWith(['gret Anna', 'Did you mean greet?'])]
    public function mistakes_are_explained(string $line, string $message): void
    {
        [$code, $text] = $this->execute($line);

        self::assertSame(1, $code);
        self::assertStringContainsString($message, $text);
    }

    #[Test]
    public function the_list_and_the_help_describe_the_commands(): void
    {
        self::assertStringContainsString('migrate:rollback', $this->execute('')[1]);
        self::assertSame([0, 'Ardesia '.Version::CURRENT."\n"], $this->execute('--version'));
        $help = $this->execute('greet --help')[1];
        self::assertSame($help, $this->execute('help greet')[1]);
        self::assertStringContainsString('greet <name>', $help);
        self::assertStringContainsString('-l, --loud', $help);
    }

    #[Test]
    public function files_are_generated_and_never_overwritten(): void
    {
        Clock::freeze('2027-01-02 03:04:05');
        [$code, $text] = $this->execute('make:model Shop/OrderLine -m');

        self::assertSame(0, $code, $text);
        self::assertStringContainsString("namespace App\\Models\\Shop;", $this->folder->read('app/Models/Shop/OrderLine.php'));
        self::assertStringContainsString("create('order_lines'", $this->folder->read('database/migrations/2027_01_02_030405_create_order_lines_table.php'));
        self::assertSame(1, $this->execute('make:model Shop/OrderLine')[0]);
    }

    #[Test]
    public function every_template_is_valid_php(): void
    {
        foreach (\Ardesia\Console\Commands\Template::cases() as $template) {
            [$code, $text] = $this->execute("make:{$template->value} sample_thing");
            self::assertSame(0, $code, $text);
        }

        $files = [...$this->folder->files('app/*/*.php'), ...$this->folder->files('database/*/*.php'), ...$this->folder->files('tests/*/*.php')];
        self::assertCount(14, $files);

        foreach ($files as $file) {
            token_get_all((string) file_get_contents($file), TOKEN_PARSE);
            self::assertStringNotContainsString('{{', (string) file_get_contents($file));
        }
    }

    #[Test]
    public function migrations_run_from_the_command_line(): void
    {
        $this->execute('make:migration create_posts_table');

        self::assertStringContainsString('not run yet', $this->execute('migrate:status')[1]);
        self::assertStringContainsString('create_posts_table', $this->execute('migrate')[1]);
        self::assertStringContainsString('already up to date', $this->execute('migrate')[1]);
        self::assertStringContainsString('create_posts_table', $this->execute('migrate --fresh')[1]);
        self::assertSame(0, $this->execute('migrate:rollback')[0]);
    }

    #[Test]
    public function production_asks_before_touching_the_database(): void
    {
        $this->execute('make:migration create_posts_table');
        $production = ['APP_ENV' => 'production'];

        self::assertSame(1, $this->execute('migrate', '', $production)[0]);
        self::assertSame(1, $this->execute('migrate', "no\n", $production)[0]);
        self::assertSame(0, $this->execute('migrate', "yes\n", $production)[0]);
        self::assertSame(0, $this->execute('migrate --fresh --force', '', $production)[0]);
    }

    #[Test]
    public function the_key_is_written_once(): void
    {
        $this->folder->write('.env', "APP_NAME=Test\nAPP_KEY=\nAPP_URL=http://x\n");
        self::assertSame(0, $this->execute('key:generate')[0]);

        self::assertMatchesRegularExpression('#^APP_NAME=Test\nAPP_KEY=base64:[A-Za-z0-9+/=]{44}\nAPP_URL=http://x\n$#', $this->folder->read('.env'));
        self::assertSame(1, $this->execute('key:generate', '', ['APP_KEY' => 'base64:abc'])[0]);
    }

    #[Test]
    public function routes_and_settings_can_be_read(): void
    {
        self::assertStringContainsString('posts.show', $this->execute('route:list')[1]);
        self::assertStringNotContainsString('posts.show', $this->execute('route:list users')[1]);
        self::assertStringContainsString('sqlite', $this->execute('about')[1]);
    }
}

#[Command('greet', 'Say hello')]
final readonly class Greet
{
    public function __construct(private Paths $paths)
    {
    }

    public function __invoke(Output $output, #[Argument('Who')] string $name, #[Option] int $times = 1, #[Option(short: 'l')] bool $loud = false): int
    {
        foreach (range(1, $times) as $ignored) {
            $output->line($loud ? strtoupper("Hello {$name}") : "Hello {$name}");
        }

        return $this->paths->base === '' ? 1 : 0;
    }
}

#[Command('total', 'Add numbers')]
final readonly class Total
{
    public function __invoke(Output $output, float ...$numbers): void
    {
        $output->line((string) array_sum($numbers));
    }
}
