<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Http;

use Ardesia\Config\Env;
use Ardesia\Container\Container;
use Ardesia\Foundation\Application;
use Ardesia\Http\Headers;
use Ardesia\Http\HttpException;
use Ardesia\Http\Method;
use Ardesia\Http\Middleware\Configured;
use Ardesia\Http\Middleware\Middleware;
use Ardesia\Http\Middleware\TrustProxies;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Ardesia\Log\LogConfig;
use Ardesia\Routing\RouteBound;
use Ardesia\Routing\Router;
use Ardesia\Routing\UrlGenerator;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RoutingTest extends TestCase
{
    private function app(Closure $routes, bool $debug = false, string|Configured ...$middleware): Application
    {
        return Application::configure(__DIR__)
            ->env(new Env(['APP_URL' => 'https://shop.test', 'APP_DEBUG' => $debug ? 'true' : 'false']))
            ->config(new LogConfig('php://memory'))
            ->middleware(...$middleware)
            ->routes($routes)
            ->create();
    }

    private function get(Application $app, string $path, array $headers = ['Accept' => 'application/json'], string $ip = '127.0.0.1'): Response
    {
        return $app->handle(new Request(Method::Get, $path, headers: new Headers($headers), ip: $ip));
    }

    #[Test]
    public function parameters_arrive_with_their_declared_type(): void
    {
        $app = $this->app(function (Router $route): void {
            $route->get('/orders/{id}/{size}', fn (Size $size, int $id): array => [$id, $size]);
            $route->get('/posts/{slug?}', fn (string $slug = 'latest'): array => [$slug]);
            $route->get('/books/{book:isbn}', fn (Book $book): array => [$book->title]);
        });

        self::assertSame('[7,"large"]', $this->get($app, '/orders/7/large')->body);
        self::assertSame('["latest"]', $this->get($app, '/posts')->body);
        self::assertSame('["città nuova"]', $this->get($app, '/posts/citt%C3%A0%20nuova')->body);
        self::assertSame('["isbn 978"]', $this->get($app, '/books/978')->body);
    }

    #[Test]
    public function the_last_parameter_can_take_the_rest_of_the_path(): void
    {
        $app = $this->app(function (Router $route): void {
            $route->get('/docs/search', fn (): string => 'search');
            $route->get('/docs/{page*}', fn (string $page): array => [$page])->name('docs');
        });

        self::assertSame('["guides/città.md"]', $this->get($app, '/docs/guides/citt%C3%A0.md')->body);
        self::assertSame('search', $this->get($app, '/docs/search')->body);
        self::assertSame(404, $this->get($app, '/docs')->status);
        self::assertSame('https://shop.test/docs/a%20b/c', $app->container->make(UrlGenerator::class)->route('docs', ['page' => 'a b/c']));

        $this->expectException(LogicException::class);
        $this->app(fn (Router $route): mixed => $route->get('/docs/{page*}/edit', fn (): string => ''));
    }

    #[Test]
    #[TestWith(['/orders/seven/large'])]
    #[TestWith(['/orders/7/huge'])]
    #[TestWith(['/books/0'])]
    #[TestWith(['/nowhere'])]
    public function a_value_that_does_not_exist_is_not_found(string $path): void
    {
        $app = $this->app(function (Router $route): void {
            $route->get('/orders/{id}/{size}', fn (int $id, Size $size): array => []);
            $route->get('/books/{book:isbn}', fn (Book $book): array => []);
        });

        self::assertSame(404, $this->get($app, $path)->status);
    }

    #[Test]
    public function the_wrong_method_answers_405_with_the_allowed_ones(): void
    {
        $app = $this->app(function (Router $route): void {
            $route->get('/posts/{id}', fn (): string => 'x');
            $route->delete('/posts/{id}', fn (): string => 'x');
        });

        $response = $app->handle(new Request(Method::Post, '/posts/1'));

        self::assertSame(405, $response->status);
        self::assertSame('GET, DELETE', $response->headers->get('Allow'));
    }

    #[Test]
    public function head_answers_like_get_without_the_body(): void
    {
        $app = $this->app(fn (Router $route) => $route->get('/', fn (): string => 'hello') && false);
        $response = $app->handle(new Request(Method::Head, '/'));

        self::assertSame(200, $response->status);
        self::assertSame('', $response->body);
    }

    #[Test]
    public function groups_share_prefix_name_and_middleware_without_leaking_them(): void
    {
        $app = $this->app(function (Router $route): void {
            $route->prefix('/api')->name('api.')->middleware(new Configured(AddHeader::class, ['value' => 'v1']))->group(function (Router $route): void {
                $route->resource('/posts', 'post', PostController::class, ['index', 'show']);
            });
            $route->get('/open', fn (): string => 'open');
        });

        self::assertSame('v1', $this->get($app, '/api/posts')->headers->get('X-Api'));
        self::assertSame('{"post":5}', $this->get($app, '/api/posts/5')->body);
        self::assertNull($this->get($app, '/open')->headers->get('X-Api'));
        self::assertSame('https://shop.test/api/posts/5?tab=a%20b', $app->container->make(UrlGenerator::class)->route('api.posts.show', ['post' => 5, 'tab' => 'a b']));
    }

    #[Test]
    public function constraints_choose_between_similar_routes(): void
    {
        $app = $this->app(function (Router $route): void {
            $route->get('/users/{id}', fn (int $id): string => 'by id')->whereNumber('id');
            $route->get('/users/{name}', fn (string $name): string => 'by name');
            $route->get('/users/me', fn (): string => 'me');
        });

        self::assertSame('by id', $this->get($app, '/users/12')->body);
        self::assertSame('by name', $this->get($app, '/users/anna')->body);
        self::assertSame('me', $this->get($app, '/users/me/')->body);
    }

    #[Test]
    public function many_routes_are_still_matched_exactly(): void
    {
        $app = $this->app(function (Router $route): void {
            foreach (range(1, 180) as $number) {
                $route->get("/section{$number}/{id}", fn (string $id): array => [$number, $id]);
            }
        });

        self::assertSame('[1,"a"]', $this->get($app, '/section1/a')->body);
        self::assertSame('[50,"b"]', $this->get($app, '/section50/b')->body);
        self::assertSame('[180,"c"]', $this->get($app, '/section180/c')->body);
    }

    #[Test]
    public function failures_hide_their_details_unless_debug_is_on(): void
    {
        $routes = fn (Router $route) => $route->get('/', fn () => throw new RuntimeException('secret <b>path</b>')) && false;

        $production = $this->get($this->app($routes), '/');
        $debug = $this->get($this->app($routes, true), '/', ['Accept' => 'text/html']);

        self::assertSame(500, $production->status);
        self::assertSame('{"message":"Internal Server Error"}', $production->body);
        self::assertStringContainsString('secret &lt;b&gt;path', $debug->body);
    }

    #[Test]
    public function global_middleware_also_sees_error_responses(): void
    {
        $app = $this->app(fn (Router $route) => $route->get('/', fn () => throw HttpException::forbidden()) && false, false, new Configured(AddHeader::class, ['value' => 'yes']));
        $response = $this->get($app, '/');

        self::assertSame(403, $response->status);
        self::assertSame('yes', $response->headers->get('X-Api'));
    }

    #[Test]
    public function forwarded_headers_count_only_from_a_trusted_proxy(): void
    {
        $routes = fn (Router $route) => $route->get('/', fn (Request $request): array => [$request->ip, $request->scheme]) && false;
        $app = $this->app($routes, false, new Configured(TrustProxies::class, ['proxies' => ['10.0.0.0/8', '::1']]));
        $headers = ['X-Forwarded-For' => '6.6.6.6, 203.0.113.9, 10.1.1.1', 'X-Forwarded-Proto' => 'https'];

        self::assertSame('["203.0.113.9","https"]', $this->get($app, '/', $headers, '10.2.3.4')->body);
        self::assertSame('["198.51.100.1","http"]', $this->get($app, '/', $headers, '198.51.100.1')->body);
    }
}

enum Size: string
{
    case Small = 'small';
    case Large = 'large';
}

final readonly class Book implements RouteBound
{
    public function __construct(public string $title)
    {
    }

    public static function fromRoute(string $value, ?string $field, Container $container): ?static
    {
        return $value === '0' ? null : new self("{$field} {$value}");
    }

    public function toRoute(?string $field): string
    {
        return "{$this->title} by {$field}";
    }
}

final class PostController
{
    public function index(): array
    {
        return [];
    }

    public function show(int $post): array
    {
        return ['post' => $post];
    }
}

final readonly class AddHeader implements Middleware
{
    public function __construct(private string $value)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request)->withHeader('X-Api', $this->value);
    }
}
