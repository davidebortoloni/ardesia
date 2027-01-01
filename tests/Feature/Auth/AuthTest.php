<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Auth;

use Ardesia\Auth\Auth;
use Ardesia\Auth\AuthConfig;
use Ardesia\Auth\Authenticatable;
use Ardesia\Auth\Authenticate;
use Ardesia\Auth\CurrentUser;
use Ardesia\Auth\Gate;
use Ardesia\Auth\MailTokens;
use Ardesia\Auth\Policy;
use Ardesia\Auth\Tokens;
use Ardesia\Cache\CacheConfig;
use Ardesia\Cache\CacheDriver;
use Ardesia\Cache\Throttle;
use Ardesia\Config\Env;
use Ardesia\Database\Database;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;
use Ardesia\Foundation\Application;
use Ardesia\Http\Method;
use Ardesia\Http\Request;
use Ardesia\Http\Response;
use Ardesia\Log\LogConfig;
use Ardesia\Models\Hidden;
use Ardesia\Models\Model;
use Ardesia\Routing\RequireSignature;
use Ardesia\Routing\Router;
use Ardesia\Routing\SignedUrls;
use Ardesia\Security\Hash;
use Ardesia\Security\PreventForgery;
use Ardesia\Session\Session;
use Ardesia\Session\SessionConfig;
use Ardesia\Session\SessionDriver;
use Ardesia\Session\StartSession;
use Ardesia\Support\Clock;
use Ardesia\Testing\Client;
use Ardesia\Validation\Data;
use Ardesia\Validation\Email;
use Ardesia\Validation\Exists;
use Ardesia\Validation\Length;
use Ardesia\Validation\Unique;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    private Application $app;

    private Client $browser;

    protected function setUp(): void
    {
        Hash::$cost = 4;
        $this->app = Application::configure(__DIR__)
            ->env(new Env([...getenv(), 'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32)), 'APP_URL' => 'https://shop.test']))
            ->config(new LogConfig('php://memory'), new AuthConfig(User::class), new SessionConfig(SessionDriver::Memory), new CacheConfig(CacheDriver::Memory))
            ->routes(self::routes(...))
            ->create();
        $schema = new Schema($this->app->container->make(Database::class)->connection());
        $schema->dropIfExists('access_tokens');
        $schema->dropIfExists('users');
        $schema->create('users', function (Table $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
        });
        $schema->create('access_tokens', function (Table $table): void {
            $table->id();
            $table->bigInteger('user_id');
            $table->string('name');
            $table->string('hash');
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('created_at');
        });
        $this->browser = new Client($this->app, 'https://shop.test');
        User::create(email: 'anna@example.test', password: 'correct horse');
        User::create(email: 'bruno@example.test', password: 'battery staple');
    }

    protected function tearDown(): void
    {
        Clock::unfreeze();
        $this->app->container->make(Database::class)->connection()->disconnect();
    }

    private static function routes(Router $route): void
    {
        $route->middleware(StartSession::class, PreventForgery::class)->group(function (Router $route): void {
            $route->get('/', fn (Session $session): array => [$session->get('greeting'), $session->errors(), $session->old('email'), $session->old('password')]);
            $route->post('/login', function (Request $request, Auth $auth): Response {
                $done = $auth->attempt($request->input->string('email', ''), $request->input->string('password', ''), $request->ip, $request->input->bool('remember'));

                return $done ? Response::redirect('/account') : Response::text('wrong', 422);
            });
            $route->post('/logout', function (Auth $auth): string {
                $auth->logout();

                return 'bye';
            });
            $route->post('/register', fn (Registration $data): string => 'welcome');
            $route->post('/greet', function (Session $session): Response {
                $session->flash('greeting', 'ciao');

                return Response::redirect('/');
            });
            $route->get('/account', fn (#[CurrentUser] User $user): string => $user->email)->middleware(Authenticate::class);
        });
        $route->get('/api/me', fn (#[CurrentUser] User $user): User => $user)->middleware(Authenticate::class, Throttle::perMinute(2));
        $route->get('/api/users/{user}', function (User $user, Gate $gate): array {
            $gate->authorize('view', $user);

            return [$gate->allows('create', User::class), $gate->allows('delete', $user)];
        });
        $route->get('/download/{file}', fn (string $file): string => $file)->name('download')->middleware(RequireSignature::class);
    }

    private function login(string $password = 'correct horse'): void
    {
        $this->browser->post('/login', ['email' => 'anna@example.test', 'password' => $password])->assertRedirect('/account');
    }

    #[Test]
    public function attempts_sent_at_the_same_moment_are_all_counted(): void
    {
        $checked = 0;

        // Every attempt starts another one while it is reading the user, as parallel requests do.
        $this->app->container->make(Database::class)->connection()->listen(function () use (&$checked): void {
            if (++$checked < 20) {
                new Client($this->app, 'https://shop.test')->post('/login', ['email' => 'anna@example.test', 'password' => "wrong {$checked}"]);
            }
        });
        $this->browser->post('/login', ['email' => 'anna@example.test', 'password' => 'wrong']);

        self::assertSame(5, $checked);
    }

    #[Test]
    public function a_visitor_logs_in_and_out(): void
    {
        $this->browser->get('/account')->assertRedirect('/login');
        $before = $this->browser->cookies;
        self::assertSame('/account', $this->browser->session()->get(Authenticate::INTENDED));
        $this->login();

        self::assertNotSame($before, $this->browser->cookies);
        self::assertSame(['__Host-session'], array_keys($this->browser->cookies));
        $this->browser->get('/account')->assertOk()->assertSee('anna@example.test');
        $this->browser->post('/logout')->assertOk();
        $this->browser->get('/account')->assertRedirect('/login');
    }

    #[Test]
    public function the_old_session_is_useless_after_login(): void
    {
        $this->browser->post('/greet');
        $old = $this->browser->cookies['__Host-session'];
        $thief = new Client($this->app, 'https://shop.test')->withCookie('__Host-session', $old);
        $this->login();

        self::assertNotSame($old, $this->browser->cookies['__Host-session']);
        $thief->get('/account')->assertRedirect('/login');
        self::assertNotSame($old, $thief->cookies['__Host-session']);
    }

    #[Test]
    public function changing_the_password_logs_out_the_other_devices(): void
    {
        $this->login();
        $user = User::query()->where('email', 'anna@example.test')->firstOrFail();
        $user->password = 'another one';
        $user->save();

        self::assertTrue(Hash::check('another one', $user->password));
        $this->browser->get('/account')->assertRedirect('/login');
    }

    #[Test]
    public function a_remembered_login_lasts_for_days(): void
    {
        $forgotten = new Client($this->app, 'https://shop.test');
        $form = ['email' => 'anna@example.test', 'password' => 'correct horse'];
        Clock::freeze('2027-01-01 10:00');
        $forgotten->post('/login', $form)->assertRedirect('/account');
        $answer = $this->browser->post('/login', $form + ['remember' => '1']);

        self::assertStringContainsString('Max-Age='. 30 * 86400, (string) $answer->header('Set-Cookie'));
        Clock::freeze('2027-01-20 10:00');
        $forgotten->get('/account')->assertRedirect('/login');
        $this->browser->get('/account')->assertOk();
        Clock::freeze('2027-02-20 10:00');
        $this->browser->get('/account')->assertRedirect('/login');
    }

    #[Test]
    public function a_token_sent_by_mail_works_once_and_for_one_purpose(): void
    {
        Clock::freeze('2027-01-01 10:00');
        $tokens = $this->app->container->make(MailTokens::class);
        $anna = User::query()->where('email', 'anna@example.test')->firstOrFail();
        $token = $tokens->create($anna, 'password');

        self::assertSame($anna->id, $tokens->user($token, 'password')?->key());
        self::assertNull($tokens->user($token, 'email'));
        self::assertNull($tokens->user(substr($token, 0, -2).'xx', 'password'));
        self::assertNull($tokens->user('', 'password'));
        Clock::freeze('2027-01-01 11:01');
        self::assertNull($tokens->user($token, 'password'));
        Clock::freeze('2027-01-01 10:30');
        $anna->password = 'a new password';
        $anna->save();
        self::assertNull($tokens->user($token, 'password'));
    }

    #[Test]
    public function too_many_wrong_passwords_have_to_wait(): void
    {
        Clock::freeze('2027-01-01 10:00:00');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->browser->post('/login', ['email' => 'anna@example.test', 'password' => 'guess'])->assertStatus(422);
        }

        $this->browser->post('/login', ['email' => 'Anna@example.test', 'password' => 'correct horse'])->assertStatus(429)->assertHeader('Retry-After', '60');
        Clock::travel('+1 minute');
        $this->login();
    }

    #[Test]
    public function other_sites_cannot_send_forms(): void
    {
        $this->login();
        $this->browser->post('/logout', headers: ['Sec-Fetch-Site' => 'cross-site'])->assertForbidden();
        $this->browser->post('/logout', headers: ['Sec-Fetch-Site' => 'same-site'])->assertForbidden();
        $this->browser->post('/logout', headers: ['Origin' => 'https://evil.test'])->assertForbidden();
        $this->browser->get('/account', ['Sec-Fetch-Site' => 'cross-site'])->assertOk();
        $this->browser->post('/logout', headers: ['Sec-Fetch-Site' => 'same-origin', 'Origin' => 'https://shop.test'])->assertOk();
    }

    #[Test]
    public function a_wrong_form_goes_back_with_its_errors(): void
    {
        $this->browser->post('/register', ['email' => 'anna@example.test', 'password' => 'secret'], ['Referer' => 'https://shop.test/join'])
            ->assertRedirect('https://shop.test/join')
            ->assertInvalid('email', 'password');

        $page = $this->browser->get('/');
        self::assertSame(['email', 'password'], array_keys((array) $page->json('1')));
        self::assertSame(['anna@example.test', null], [$page->json('2'), $page->json('3')]);
        self::assertSame([], $this->browser->get('/')->json('1'));
        $this->browser->post('/register', [], ['Referer' => 'https://evil.test/'])->assertRedirect('/');
        $this->browser->json(Method::Post, '/register', ['email' => 'new@example.test', 'password' => 'long enough', 'invited_by' => 99])->assertInvalid('invited_by');
        $this->browser->post('/register', ['email' => 'new@example.test', 'password' => 'long enough', 'invited_by' => '1'])->assertOk();
    }

    #[Test]
    public function flashed_values_last_one_request(): void
    {
        $this->browser->post('/greet')->assertRedirect('/');

        self::assertSame('ciao', $this->browser->get('/')->json('0'));
        self::assertNull($this->browser->get('/')->json('0'));
    }

    #[Test]
    public function visitors_without_data_get_no_cookie(): void
    {
        $this->browser->get('/')->assertOk();

        self::assertSame([], $this->browser->cookies);
    }

    #[Test]
    public function tokens_open_the_api(): void
    {
        Clock::freeze('2027-01-01 10:00:00');
        $tokens = $this->app->container->make(Tokens::class);
        $anna = User::query()->firstOrFail();
        $token = $tokens->create($anna, 'phone', Clock::in(3600));
        $api = new Client($this->app)->withToken($token);

        $api->json(Method::Get, '/api/me')->assertOk()->assertJson(['email' => 'anna@example.test', 'password' => null])->assertHeader('X-RateLimit-Remaining', '1');
        $api->json(Method::Get, '/api/me')->assertOk();
        $api->json(Method::Get, '/api/me')->assertStatus(429);
        Clock::travel('+61 minutes');
        $api->json(Method::Get, '/api/me')->assertUnauthorized();
        Clock::freeze('2027-01-01 10:02:00');
        $api->json(Method::Get, '/api/me')->assertOk();
        $tokens->revoke($token);
        $api->json(Method::Get, '/api/me')->assertUnauthorized();
        new Client($this->app)->json(Method::Get, '/api/me')->assertUnauthorized();
        new Client($this->app)->withToken('1_'.str_repeat('x', 48))->json(Method::Get, '/api/me')->assertUnauthorized();
    }

    #[Test]
    public function policies_decide(): void
    {
        $url = '/api/users/1';
        $this->browser->json(Method::Get, $url)->assertOk();
        $this->browser->json(Method::Get, '/api/users/2')->assertForbidden();
        self::assertSame([false, false], $this->browser->json(Method::Get, $url)->json());
    }

    #[Test]
    public function signed_addresses_cannot_be_changed(): void
    {
        Clock::freeze('2027-01-01 10:00:00');
        $url = $this->app->container->make(SignedUrls::class)->route('download', ['file' => 'città 1', 'page' => 2], 60);

        $this->browser->get($url)->assertOk()->assertSee('città 1');
        $this->browser->get(str_replace('page=2', 'page=3', $url))->assertForbidden();
        $this->browser->get(str_replace('%201', '%202', $url))->assertForbidden();
        $this->browser->get('/download/a')->assertForbidden();
        Clock::travel('+61 seconds');
        $this->browser->get($url)->assertForbidden();
    }
}

#[Policy(UserPolicy::class)]
final class User extends Model implements Authenticatable
{
    public int $id;

    public string $email;

    #[Hidden]
    public string $password {
        set => Hash::make($value);
    }

    public function passwordHash(): string
    {
        return $this->password;
    }
}

final class UserPolicy
{
    public function view(?User $user, User $shown): bool
    {
        return $shown->id === 1 || $user?->id === $shown->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function delete(?User $user, User $deleted): bool
    {
        return $user?->id === $deleted->id;
    }
}

final readonly class Registration extends Data
{
    public function __construct(
        #[Email, Unique('users', 'email')]
        public string $email,
        #[Length(min: 8)]
        public string $password,
        #[Exists('users', 'id')]
        public ?int $invitedBy = null,
    ) {
    }
}
