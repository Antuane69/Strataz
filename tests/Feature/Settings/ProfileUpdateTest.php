<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('account.index'));

        $response->assertOk()->assertInertia(fn ($page) => $page->component('account/index'));
    }

    public function test_legacy_profile_settings_url_redirects_to_the_account_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('account.index'));
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('account.index'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('account.index'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_profile_updates_are_limited_to_the_authenticated_user_and_allowed_fields(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user)->patch(route('profile.update'), [
            'id' => $other->id, 'name' => 'Usuario actualizado', 'email' => 'UPDATED@example.com',
            'phone' => '+52 555 123 4567', 'is_admin' => true, 'es_admin' => true,
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Usuario actualizado', $user->name);
        $this->assertSame('updated@example.com', $user->email);
        $this->assertSame('+52 555 123 4567', $user->phone);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertFalse($user->is_admin);
        $this->assertFalse($user->es_admin);
        $this->assertSame($other->name, $other->fresh()->name);
        $this->assertSame($other->email, $other->fresh()->email);
    }

    public function test_user_can_delete_their_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('account.index'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('account.index'));

        $this->assertNotNull($user->fresh());
    }
}
