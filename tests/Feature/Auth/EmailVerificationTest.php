<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_users_see_verification_notice_and_cannot_access_private_dashboard(): void
    {
        $user = User::factory()->unverified()->create();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertInertia(fn (Assert $page) => $page
            ->component('auth/verify-email')->where('auth.user.email', $user->email));
        $this->get(route('security.edit'))->assertRedirect(route('verification.notice'));
    }

    public function test_email_can_be_verified_and_verified_user_returns_to_summary(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $this->actingAs($user)->get($url)->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->get(route('dashboard'))->assertRedirect(route('home'));
    }

    public function test_expired_or_wrong_user_verification_links_do_not_verify_email(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $other->id, 'hash' => sha1($other->email),
        ]))->assertForbidden();
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
        $this->assertFalse($other->refresh()->hasVerifiedEmail());
    }

    public function test_unverified_users_can_resend_verification_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->from(route('verification.notice'))->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))->assertSessionHas('status', 'verification-link-sent');
        Notification::assertSentTo($user, VerifyEmail::class);
    }
}
