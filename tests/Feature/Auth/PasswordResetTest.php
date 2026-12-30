<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get(route('password.request'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/forgot-password'));
    }

    public function test_reset_password_link_can_be_requested()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->get($notification->toMail($user)->actionUrl);

            $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/reset-password')
                ->where('email', $user->email)->where('token', $notification->token));

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'NewSecurePass123!',
                'password_confirmation' => 'NewSecurePass123!',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            $this->assertTrue(Hash::check('NewSecurePass123!', $user->refresh()->password));
            $this->assertFalse(Password::broker()->tokenExists($user, $notification->token));
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'NewSecurePass123!'])->assertRedirect(route('dashboard', absolute: false));
            $this->assertAuthenticatedAs($user);

            return true;
        });
    }

    public function test_password_cannot_be_reset_with_invalid_token(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_password_reset_token_expires(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        $this->travel(61)->minutes();

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->email, 'password' => 'NewSecurePass123!', 'password_confirmation' => 'NewSecurePass123!',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_password_reset_requires_the_same_secure_password_rules_as_registration(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->email, 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_password_reset_response_does_not_reveal_whether_account_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        $status = session('status');
        $this->from(route('password.request'))->post(route('password.email'), ['email' => 'unknown@example.com'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', $status);
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_registration_and_password_reset_deliver_mail_to_the_configured_test_transport(): void
    {
        config(['mail.default' => 'array']);
        $this->post(route('register.store'), [
            'name' => 'Test', 'email' => 'test-mail@example.com', 'password' => 'SecurePass123!', 'password_confirmation' => 'SecurePass123!',
        ])->assertSessionHasNoErrors();
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->post(route('password.email'), ['email' => 'test-mail@example.com'])->assertSessionHasNoErrors();

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('email/verify/', $messages[0]->getOriginalMessage()->getHtmlBody());
        $this->assertStringContainsString('reset-password/', $messages[1]->getOriginalMessage()->getHtmlBody());
    }
}
