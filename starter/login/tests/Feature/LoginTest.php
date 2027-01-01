<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Ardesia\Support\Clock;
use Ardesia\Testing\CleanDatabase;
use Database\Factories\UserFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use CleanDatabase;

    private const string PASSWORD = 'correct horse battery';

    #[Test]
    public function a_visitor_signs_up(): void
    {
        $this->get('/account')->assertRedirect('/login');
        $this->post('/signup', ['name' => 'Ada', 'email' => 'ada@example.test', 'password' => self::PASSWORD])->assertRedirect('/account');

        $this->get('/account')->assertOk()->assertSee('Hi Ada');
        $this->assertStored(User::class, name: 'Ada', email: 'ada@example.test');
    }

    #[Test]
    public function a_wrong_form_says_what_to_change(): void
    {
        new UserFactory()->create(email: 'ada@example.test');
        $this->post('/signup', ['name' => 'Ada', 'email' => 'ada@example.test', 'password' => 'short'], ['Referer' => 'https://app.test/signup'])->assertRedirect('https://app.test/signup');

        $this->get('/signup')->assertSee('value="ada@example.test"')->assertSee('aria-invalid="true"')->assertDontSee('value="short"');
    }

    #[Test]
    public function a_user_logs_in_and_out(): void
    {
        $user = new UserFactory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'not this one'])->assertInvalid('email');
        $this->get('/account')->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/account');
        $this->get('/account')->assertOk();
        $this->post('/logout')->assertRedirect('/');

        $this->get('/account')->assertRedirect('/login');
    }

    #[Test]
    public function a_forgotten_password_is_replaced(): void
    {
        $user = new UserFactory()->create();
        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect('/forgot-password');
        $this->get('/forgot-password')->assertSee('a link is on its way');
        $link = $this->linkSentTo($user);

        $this->get($link)->assertOk();
        $this->post($link, ['password' => 'a much better one'])->assertRedirect('/account');
        $this->get($link)->assertStatus(410);
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'a much better one'])->assertRedirect('/account');
    }

    #[Test]
    public function nobody_learns_who_has_an_account(): void
    {
        $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertRedirect('/forgot-password');

        $this->get('/forgot-password')->assertSee('a link is on its way');
        self::assertSame([], $this->sentMails());
    }

    #[Test]
    public function the_link_lasts_one_hour(): void
    {
        $user = new UserFactory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);
        $link = $this->linkSentTo($user);
        Clock::travel('+61 minutes');

        $this->get($link)->assertStatus(410);
    }

    private function linkSentTo(User $user): string
    {
        $mail = (string) $this->assertMailSent($user->email, 'Choose a new password')->html;
        self::assertSame(1, preg_match('#https://app\.test/reset-password/[\w-]+#', $mail, $match));

        return $match[0] ?? '';
    }
}
