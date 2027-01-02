<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_strataz_registration_and_legacy_links_are_available(): void
    {
        $this->get(route('public.registrarme'))->assertRedirect(route('register'));
        $this->get(route('public.iniciar-sesion'))->assertRedirect(route('login'));
        $this->get(route('register'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')->has('passwordRules'));
    }

    public function test_registration_creates_unverified_user_and_sends_verification_email(): void
    {
        Notification::fake();

        $this->post(route('register.store'), [
            'name' => 'Usuario PixelStats', 'email' => 'USER@example.com', 'phone' => '+52 555 123 4567',
            'password' => 'SecurePass123!', 'password_confirmation' => 'SecurePass123!',
            'is_admin' => true, 'es_admin' => true,
        ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'user@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('SecurePass123!', $user->password));
        $this->assertSame('+52 555 123 4567', $user->phone);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertFalse($user->is_admin);
        $this->assertFalse($user->es_admin);
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_registration_requires_a_unique_email_and_secure_confirmed_password(): void
    {
        $existing = User::factory()->create();
        $this->post(route('register.store'), [
            'name' => 'Test', 'email' => $existing->email, 'phone' => 'incorrecto',
            'password' => 'password', 'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['email', 'phone', 'password']);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_phone_is_optional(): void
    {
        Notification::fake();
        $this->post(route('register.store'), [
            'name' => 'Test', 'email' => 'no-phone@example.com',
            'password' => 'SecurePass123!', 'password_confirmation' => 'SecurePass123!',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'no-phone@example.com', 'phone' => null]);
    }
}
