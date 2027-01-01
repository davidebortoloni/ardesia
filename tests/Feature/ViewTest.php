<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature;

use Ardesia\Config\Env;
use Ardesia\Console\Command;
use Ardesia\Console\Kernel as ConsoleKernel;
use Ardesia\Console\Output;
use Ardesia\Foundation\AppConfig;
use Ardesia\Foundation\Application;
use Ardesia\Foundation\Environment;
use Ardesia\Http\HttpException;
use Ardesia\Log\LogConfig;
use Ardesia\Mail\MailConfig;
use Ardesia\Mail\MailDriver;
use Ardesia\Mail\Mailer;
use Ardesia\Mail\MemoryTransport;
use Ardesia\Mail\Message;
use Ardesia\Mail\Transport;
use Ardesia\Pagination\Page;
use Ardesia\Pagination\PageRequest;
use Ardesia\Routing\Router;
use Ardesia\Session\SessionConfig;
use Ardesia\Session\SessionDriver;
use Ardesia\Session\StartSession;
use Ardesia\Testing\Client;
use Ardesia\Tests\Support\TemporaryFolder;
use Ardesia\Validation\Data;
use Ardesia\Validation\Length;
use Ardesia\View\Html;
use Ardesia\View\TemplateError;
use Ardesia\View\View;
use Ardesia\View\Views;
use LogicException;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ViewTest extends TestCase
{
    private TemporaryFolder $folder;

    private Application $app;

    #[Before]
    protected function start(): void
    {
        $this->folder = new TemporaryFolder();
        $this->app = $this->app();
    }

    #[After]
    protected function stop(): void
    {
        $this->folder->delete();
    }

    private function app(bool $debug = true): Application
    {
        return Application::configure($this->folder->path)
            ->env(new Env([]))
            ->config(
                new LogConfig('php://memory'),
                new AppConfig(environment: Environment::Testing, debug: $debug, url: 'https://shop.test', key: 'base64:'.base64_encode(str_repeat('k', 32))),
                new SessionConfig(SessionDriver::Memory),
                new MailConfig(MailDriver::Memory, 'shop@example.test'),
            )
            ->routes(function (Router $route): void {
                $route->get('/posts/{id}', fn (string $id): View => new View('post', title: "Post <{$id}>"))->name('posts.show');
                $route->get('/missing', fn () => throw HttpException::notFound());
                $route->get('/broken', fn () => new View('broken'));
                $route->middleware(StartSession::class)->group(function (Router $route): void {
                    $route->get('/form', fn (): View => new View('form'));
                    $route->put('/form', fn (SignupForm $signup): string => "put {$signup->name}");
                });
            })
            ->create();
    }

    private function view(string $template, mixed ...$data): string
    {
        $this->folder->write('views/test.chalk.php', $template);

        return $this->app->container->scope()->make(Views::class)->render('test', ...$data);
    }

    #[Test]
    public function values_are_escaped_unless_they_are_markup(): void
    {
        self::assertSame(
            "&lt;b&gt; &quot;&apos;\n<i>x</i> <b>y</b> 3.5  1\n{{ kept }} s",
            $this->view("{{ \$text }} {{ '\"\\'' }}\n{{ \$html }} {!! '<b>y</b>' !!} {{ 3.5 }} {{ null }} {{ true }}{{-- a\ncomment --}}\n@{{ kept }} {{ \Ardesia\Tests\Feature\ShirtSize::Small }}", text: '<b>', html: new Html('<i>x</i>')),
        );
    }

    #[Test]
    public function text_that_looks_like_a_directive_stays_text(): void
    {
        $template = "me@if.test @media (min-width: 1px) {} @click=\"go()\" <?php echo 1 ?> <?xml?>\n";

        self::assertSame($template.'@if', $this->view($template.'@@if'));
        self::assertSame(' {{ $x }} @if ', $this->view('@verbatim {{ $x }} @if @endverbatim'));
    }

    #[Test]
    public function only_the_lines_of_directives_disappear(): void
    {
        $template = "<ul>\n  @if (true)\n  <li>{{ 'a' }}</li>\n  @endif\n</ul>\nHello @if (true)you @endif\nall {{-- hi --}}\nof\n{{-- bye --}}\nyou\n";

        self::assertSame("<ul>\n    <li>a</li>\n  </ul>\nHello you \nall \nof\nyou\n", $this->view($template));
    }

    #[Test]
    public function conditions_and_loops_work(): void
    {
        $template = <<<'CHALK'
            @foreach ($groups as $name => [$first, $second])
            {{ $loop->number }}/{{ $loop->count }}{{ $loop->last ? '.' : ',' }} {{ $name }}{{ $second }}
            @foreach ([1, 2, 3] as $n)
            @continue($n === 2)
            {{ $loop->parent->index }}{{ $n }}
            @endforeach
            @endforeach
            @forelse ([] as $x)
            never
            @empty
            none
            @endforelse
            @for ($i = 0; $i < 3; $i++) {{ $i }} @break($i === 1) @endfor
            @unless (strlen(')') > 1) yes @elseif (true) no @else no @endunless
            @isset($groups['z']) no @endisset
            @php($total = count($groups))
            @php
            $total++;
            @endphp
            {{ $total }} @class(['a', 'b' => false, 'c' => true]) <input @checked($total > 1) @disabled(false)>
            CHALK;

        self::assertSame(
            ['1/2,', 'x2', '01', '03', '2/2.', 'y4', '11', '13', 'none', '0', '1', 'yes', '3', 'class="a', 'c"', '<input', 'checked', '>'],
            preg_split('/\s+/', trim($this->view($template, groups: ['x' => [1, 2], 'y' => [3, 4]]))),
        );
    }

    #[Test]
    public function components_split_their_props_from_the_other_attributes(): void
    {
        $this->folder->write('views/components/forms/field.chalk.php', <<<'CHALK'
            @props(string $label, bool $isLarge = false, ?Html $help = null)
            <label {{ $attributes->merge(['class' => 'field', 'for' => 'x']) }}>{{ $label }}{{ $isLarge ? '!' : '' }} {{ $slot }}</label>
            @isset($help)<small>{{ $help }}</small>@endisset
            CHALK);

        self::assertSame(
            "<label class=\"field wide\" for=\"x\" id=\"a&amp;b\" hidden :class=\"{ on }\" @click=\"go\">Your &lt;name&gt;! <b>in</b></label>\n<small>Help &lt;me&gt;</small>\n<label class=\"field\" for=\"x\">B </label>\n",
            $this->view(<<<'CHALK'
                <x-forms.field label="Your {{ $name }}" :is-large="1 > 0" class="wide" id="a&amp;b"
                    hidden :title="null" ::class="{ on }" @click="go">
                    <b>in</b>
                    <x-slot:help>Help {{ '<me>' }}</x-slot:help>
                </x-forms.field>
                <x-forms.field label="B" />

                CHALK, name: '<name>'),
        );
    }

    #[Test]
    public function a_layout_is_a_component_that_can_receive_scripts(): void
    {
        $this->folder->write('views/components/layout.chalk.php', "@props(string \$title)\n<title>{{ \$title }}</title>@stack('scripts')<main>{{ \$slot }}</main>@include('foot', year: 2027)");
        $this->folder->write('views/foot.chalk.php', '{{ $year }} {{ isset($title) ? 1 : 0 }}');

        self::assertSame('<title>Home</title><script></script><main>Hi</main>2027 0', $this->view('<x-layout title="Home">Hi @push(\'scripts\')<script></script>@endpush</x-layout>'));
    }

    #[Test]
    public function addresses_texts_and_data_are_ready_to_print(): void
    {
        $this->folder->write('public/app.css', 'body{}');
        $this->folder->write('lang/en.php', "<?php return ['hello' => 'Hi :name', 'cart' => 'one <b>|:count <b>'];");
        $version = substr(hash('xxh128', 'body{}'), 0, 10);

        self::assertSame(
            "https://shop.test/posts/a%20b?q=1&amp;r=2 https://shop.test/app.css?v={$version} https://shop.test/x Hi Anna 3 &lt;b&gt; \\u003C/script\\u003E",
            str_replace('"', '', $this->view("@route('posts.show', id: 'a b', q: 1, r: 2) @asset('app.css') @url('/x') @t('hello', name: 'Anna') @choose('cart', 3) @json('</script>')")),
        );
    }

    /** @param int<1, max> $line */
    #[Test]
    #[TestWith(["a\n@if (true)\nb", 2, '@if is never closed.'])]
    #[TestWith(["@if (true)\n@foreach ([] as \$x)\n@endif", 3, '@endif closes nothing: @foreach of line 2 is still open.'])]
    #[TestWith(["\n@if\n", 2, '@if needs its arguments in parentheses. To write it as a text, double the @.'])]
    #[TestWith(["<x-a>\n</x-b>", 2, '</x-b> closes nothing: <x-a> of line 1 is still open.'])]
    #[TestWith(["@foreach (\$x)\n@endforeach", 1, '@foreach is written as @foreach ($posts as $post).'])]
    #[TestWith(["\n\n{{ 1 + }}", 3, 'syntax error, unexpected token ")" in the view [test]'])]
    #[TestWith(['<x-a =x/>', 1, 'The attributes of <x-a> cannot be read near [=x].'])]
    #[TestWith(['@else', 1, '@else is not inside a condition.'])]
    public function a_mistake_points_at_its_line(string $template, int $line, string $message): void
    {
        try {
            $this->view($template);
            self::fail('The mistake was not found.');
        } catch (TemplateError $error) {
            self::assertSame([$message, $line, "{$this->folder->path}/views/test.chalk.php"], [$error->getMessage(), $error->getLine(), $error->getFile()]);
        }
    }

    /** @param array<string, mixed> $data */
    #[Test]
    #[TestWith([[], 'The view [test] needs $size.'])]
    #[TestWith([['size' => 1, 'colour' => 'red'], 'The view [test] has no prop called $colour.'])]
    #[TestWith([['size' => '1'], 'The prop $size of the view [test] must be of type int, string given.'])]
    public function props_are_checked(array $data, string $message): void
    {
        $this->expectExceptionObject(new TemplateError($message));
        $this->view('@props(int $size)', ...$data);
    }

    #[Test]
    public function a_view_that_fails_writes_nothing_and_shows_the_line_of_the_template(): void
    {
        $this->folder->write('views/broken.chalk.php', "before\n\n{{ strtoupper([]) }}");
        $level = ob_get_level();
        $page = new Client($this->app, 'https://shop.test')->get('/broken')->assertStatus(500)
            ->assertSee('<p class="where"><code>views/broken.chalk.php:3</code></p>')
            ->assertSee('<span class="hit"><b>3</b>{{ strtoupper([]) }}</span>');

        self::assertSame($level, ob_get_level());
        self::assertStringStartsWith('<!doctype html>', $page->response->body);
    }

    #[Test]
    public function a_changed_view_is_compiled_again_in_development(): void
    {
        $views = $this->app->container->scope()->make(Views::class);
        $file = $this->folder->write('views/page.chalk.php', 'one');
        self::assertSame('one', $views->render('page'));
        file_put_contents($file, 'two');

        self::assertSame('two', $views->render('page'));
        self::assertCount(1, glob("{$this->folder->path}/storage/views/page-*") ?: []);
    }

    #[Test]
    #[TestWith(['../secret'])]
    #[TestWith(['a/b'])]
    #[TestWith(['a..b'])]
    public function the_name_of_a_view_is_never_a_path(string $name): void
    {
        $this->expectException(LogicException::class);
        $this->app->container->scope()->make(Views::class)->render($name);
    }

    #[Test]
    public function a_route_can_return_a_view_and_errors_have_their_own(): void
    {
        $this->folder->write('views/post.chalk.php', '<h1>{{ $title }}</h1>');
        $this->folder->write('views/errors/404.chalk.php', "@props(int \$status, string \$message)\nLost: {{ \$message }}");
        $client = new Client($this->app, 'https://shop.test');

        $client->get('/posts/7')->assertOk()->assertSee('<h1>Post &lt;7&gt;</h1>')->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $client->get('/nowhere')->assertNotFound()->assertSee('Lost: Not Found');
        $client->get('/missing', ['Accept' => 'application/json'])->assertNotFound()->assertHeader('Content-Type', 'application/json');

        // A mistake in the error page still leaves the simple one.
        $this->folder->write('views/errors/404.chalk.php', '{{ nothing_here() }}');
        new Client($this->app(debug: false), 'https://shop.test')->get('/nowhere')->assertNotFound()->assertSee('<h1>404</h1>');
    }

    #[Test]
    public function a_form_comes_back_with_its_errors_and_its_values(): void
    {
        $this->folder->write('views/form.chalk.php', <<<'CHALK'
            <form method="post">@method('put')
            <input name="name" value="@old('name', 'start')">
            @error('name')<p>{{ $message }}</p>@enderror {{ count($view->errors()) }}</form>
            CHALK);
        $client = new Client($this->app, 'https://shop.test');
        $client->get('/form')->assertSee('<input type="hidden" name="_method" value="PUT">')->assertSee('value="start"')->assertSee(' 0</form>');
        $client->post('/form', ['_method' => 'put', 'name' => '"'], ['Referer' => 'https://shop.test/form'])->assertRedirect('https://shop.test/form');
        $client->get('/form')->assertSee('value="&quot;"')->assertSee('<p>')->assertSee(' 1</form>');
        $client->post('/form', ['_method' => 'put', 'name' => 'Anna'])->assertOk()->assertSee('put Anna');
    }

    #[Test]
    public function a_warning_in_a_command_stops_it(): void
    {
        $this->app->container->make(ConsoleKernel::class)->add(Careless::class);
        $output = fopen('php://memory', 'w+') ?: throw new RuntimeException();

        self::assertSame(1, $this->app->console(['careless'], new Output($output)));
        rewind($output);
        self::assertStringContainsString('Undefined array key "b"', (string) stream_get_contents($output));
    }

    #[Test]
    public function pages_of_results_have_links(): void
    {
        $html = $this->view('<x-pagination :$page class="small" />', page: new Page([1, 2], 6, new PageRequest(2, 2, '/posts', ['q' => '<a>'])));

        self::assertStringContainsString('<nav class="pagination small" aria-label="Pages">', $html);
        self::assertStringContainsString('<a href="/posts?q=%3Ca%3E&amp;page=2" aria-current="page">2</a>', $html);
        self::assertSame(5, substr_count($html, '<a '));
        self::assertSame('', $this->view('<x-pagination :$page />', page: new Page([1], 1, new PageRequest())));
    }

    #[Test]
    public function a_mail_can_be_a_view(): void
    {
        $this->folder->write('views/mails/welcome.chalk.php', "<x-mail title=\"Welcome\">\n<h1>Hi {{ \$name }}</h1>\n<x-mail.button href=\"@url('/start')\">Start</x-mail.button>\n</x-mail>");
        $this->app->container->scope()->make(Mailer::class)->send(new Message('Welcome')->view('mails.welcome', name: 'Anna & Bruno'), 'anna@example.test');
        $transport = $this->app->container->make(Transport::class);
        self::assertInstanceOf(MemoryTransport::class, $transport);

        self::assertStringContainsString('<h1>Hi Anna &amp; Bruno</h1>', (string) $transport->sent[0]->html);
        self::assertStringContainsString('<a href="https://shop.test/start"', (string) $transport->sent[0]->html);
    }

    #[Test]
    public function every_view_can_be_checked_before_a_release(): void
    {
        $quiet = fopen('php://memory', 'w+') ?: throw new RuntimeException();
        $this->folder->write('views/good.chalk.php', '{{ 1 }}');
        self::assertSame(0, $this->app->console(['make:view', 'posts.show'], new Output($quiet)));
        self::assertSame(0, $this->app->console(['make:component', 'big-card'], new Output($quiet)));
        self::assertSame(0, $this->app->console(['views:compile'], new Output($quiet)));
        self::assertFileExists("{$this->folder->path}/views/components/big-card.chalk.php");

        $this->folder->write('views/bad.chalk.php', "\n@if (1)");
        self::assertSame(1, $this->app->console(['views:compile'], new Output($quiet)));
        rewind($quiet);
        self::assertStringContainsString('/views/bad.chalk.php:2 @if is never closed.', (string) stream_get_contents($quiet));
    }
}

#[Command('careless', 'Reads what is not there')]
final readonly class Careless
{
    /** @param array<string, int> $numbers */
    public function __construct(private array $numbers = ['a' => 1])
    {
    }

    public function __invoke(): int
    {
        return $this->numbers['b'];
    }
}

enum ShirtSize: string
{
    case Small = 's';
}

final readonly class SignupForm extends Data
{
    public function __construct(#[Length(min: 2)] public string $name)
    {
    }
}
