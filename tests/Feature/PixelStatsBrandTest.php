<?php

namespace Tests\Feature;

use App\Jobs\PrepareFootballFixture;
use App\Jobs\PrepareNflGame;
use App\Models\User;
use App\Services\ProviderClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PixelStatsBrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_and_legacy_timezone_headers_are_supported(): void
    {
        config(['pixelstats.sports.key' => null]);
        Http::preventStrayRequests();
        Queue::fake();
        $this->assertSame('PixelStats', config('app.name'));

        $this->get(route('home'), ['X-Strataz-Timezone' => 'America/Mexico_City'])->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('timezone', 'America/Mexico_City'))
            ->assertSessionHas('pixelstats.timezone', 'America/Mexico_City');
        $this->get(route('home'), ['X-PixelStats-Timezone' => 'America/New_York', 'X-Strataz-Timezone' => 'UTC'])->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('timezone', 'America/New_York'));
        Http::assertNothingSent();
    }

    public function test_new_commands_and_queues_keep_compatibility_with_existing_installations(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $this->artisan('pixelstats:admin-access', ['user' => (string) $user->id])->assertSuccessful();
        $this->assertTrue($user->refresh()->is_admin);
        $this->artisan('strataz:admin-access', ['user' => (string) $user->id, '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->refresh()->is_admin);

        config(['pixelstats.queue_connection' => 'pixelstats']);
        $nfl = new PrepareNflGame(1);
        $football = new PrepareFootballFixture(1);
        $this->assertSame('pixelstats', $nfl->connection);
        $this->assertSame('pixelstats', $nfl->queue);
        $this->assertSame('pixelstats-football', $football->queue);
        $this->assertSame('database', config('queue.connections.strataz.driver'));
    }

    public function test_legacy_cache_namespace_preserves_provider_quota_counters(): void
    {
        config(['pixelstats.cache_namespace' => 'strataz', 'pixelstats.sports.key' => 'test', 'pixelstats.sports.daily_limit' => 100]);
        Cache::put('strataz:quota:sports:'.now('UTC')->toDateString(), 73, now()->addDay());
        $provider = app(ProviderClient::class);
        $this->assertSame(73, $provider->quotaSnapshot('sports')['used']);
        $this->assertFalse($provider->sportsQuotaAvailable('sports'));
        $this->assertTrue($provider->sportsQuotaAvailable('sports', 'closing'));
        config(['pixelstats.cache_namespace' => 'pixelstats']);
        $this->assertSame(0, $provider->quotaSnapshot('sports')['used']);
    }
}
