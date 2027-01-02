<?php

namespace Tests\Feature;

use App\Jobs\FinalizeNflGame;
use App\Jobs\ForceRefreshNflGameData;
use App\Jobs\PrepareFootballFixture;
use App\Jobs\PrepareNflGame;
use App\Jobs\SyncAdminCalendar;
use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Models\User;
use App\Services\FootballDataService;
use App\Services\NflDataService;
use App\Services\ProviderClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ApiQuotaProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        config([
            'pixelstats.sports.key' => 'sports-test', 'pixelstats.football.key' => 'football-test',
            'pixelstats.sports.daily_limit' => 100, 'pixelstats.football.daily_limit' => 100,
            'pixelstats.public_refresh_minutes' => 30, 'pixelstats.queue_connection' => 'sync',
        ]);
        Http::preventStrayRequests();
        Http::fake(['*.api-sports.io/*' => Http::response(['errors' => [], 'response' => []])]);
    }

    public function test_public_refresh_cooldown_is_shared_between_visitors_and_automatic_requests(): void
    {
        Queue::fake();
        $game = NflGame::factory()->create(['detail_status' => 'ready']);
        $fixture = FootballFixture::factory()->create(['detail_status' => 'ready']);

        $this->post(route('public.detalle.force-refresh', $game))->assertRedirect();
        $game->refresh()->update(['detail_status' => 'ready']);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.7'])->post(route('public.detalle.force-refresh', $game))->assertRedirect();
        Queue::assertPushed(ForceRefreshNflGameData::class, 1);
        $this->get(route('public.detalle', $game))->assertOk();
        Queue::assertNotPushed(PrepareNflGame::class);

        $this->get(route('football.show', $fixture))->assertOk();
        Queue::assertPushed(PrepareFootballFixture::class, 1);
        $fixture->refresh()->update(['detail_status' => 'ready']);
        $this->post(route('football.refresh', $fixture))->assertRedirect();
        Queue::assertPushed(PrepareFootballFixture::class, 1);

        $this->travel(31)->minutes();
        $this->post(route('public.detalle.force-refresh', $game))->assertRedirect();
        Queue::assertPushed(ForceRefreshNflGameData::class, 2);
    }

    public function test_recent_data_is_reused_and_the_football_minute_limit_does_not_spend_daily_quota(): void
    {
        Queue::fake();
        $fixture = FootballFixture::factory()->create(['detail_status' => 'ready', 'detail_updated_at' => now()]);
        $this->post(route('football.refresh', $fixture))->assertRedirect();
        Queue::assertNothingPushed();

        $providers = app(ProviderClient::class);
        for ($i = 1; $i <= 10; $i++) {
            $this->assertNull($providers->football('odds', ['fixture' => $i], 0, true)['error']);
        }
        $this->assertStringContainsString('Límite por minuto', $providers->football('odds', ['fixture' => 11], 0, true)['error']);
        $this->assertSame(90, $providers->quotaSnapshot('football')['remaining']);
        Http::assertSentCount(10);
        $this->travel(61)->seconds();
        $this->assertNull($providers->football('odds', ['fixture' => 11], 0, true)['error']);
        Http::assertSentCount(11);
    }

    public function test_manual_requests_across_both_leagues_share_the_ip_rate_limit(): void
    {
        Queue::fake();
        $game = NflGame::factory()->create();
        $fixture = FootballFixture::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route($i % 2 === 0 ? 'public.detalle.force-refresh' : 'football.refresh', $i % 2 === 0 ? $game : $fixture))->assertRedirect();
        }
        $this->post(route('football.refresh', $fixture))->assertTooManyRequests();
        Queue::assertPushed(ForceRefreshNflGameData::class, 1);
        Queue::assertPushed(PrepareFootballFixture::class, 1);
        Http::assertNothingSent();
    }

    public function test_provider_rate_limit_recovers_after_minute_and_daily_reset_without_cached_errors(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'v3.football.api-sports.io/*' => Http::sequence()->push([], 429, ['x-ratelimit-requests-remaining' => '99'])->push(['errors' => [], 'response' => []]),
            'v1.american-football.api-sports.io/*' => Http::sequence()->push([], 429, ['x-ratelimit-requests-remaining' => '0'])->push(['errors' => [], 'response' => []]),
        ]);
        $this->travelTo(now('UTC')->endOfDay()->subMinutes(2));
        $providers = app(ProviderClient::class);
        $this->assertStringContainsString('Límite por minuto', $providers->football('odds', ['fixture' => 10], 180)['error']);
        $this->assertStringContainsString('Límite por minuto', $providers->football('odds', ['fixture' => 11], 180)['error']);
        Http::assertSentCount(1);
        $this->travel(61)->seconds();
        $this->assertNull($providers->football('odds', ['fixture' => 10], 180)['error']);
        $this->assertNotNull($providers->sports('odds', ['game' => 10], 360)['error']);
        $this->assertSame(0, $providers->quotaSnapshot('sports')['remaining']);
        $this->travel(2)->minutes();
        $this->assertNull($providers->sports('odds', ['game' => 10], 360)['error']);
        Http::assertSentCount(4);
    }

    public function test_authenticated_user_cannot_bypass_the_rate_limit_by_changing_ip(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $game = NflGame::factory()->create();
        $this->actingAs($user);
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$i])->post(route('public.detalle.force-refresh', $game))->assertRedirect();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.6'])->post(route('public.detalle.force-refresh', $game))->assertTooManyRequests();
        Queue::assertPushed(ForceRefreshNflGameData::class, 1);
        Http::assertNothingSent();
    }

    public function test_daily_reserves_are_independent_and_cached_data_remains_available(): void
    {
        config(['pixelstats.sports.daily_limit' => 10, 'pixelstats.football.daily_limit' => 10]);
        $providers = app(ProviderClient::class);

        foreach (['sports', 'football'] as $provider) {
            for ($i = 1; $i <= 7; $i++) {
                $this->assertNull($providers->{$provider}('odds', ['game' => $i], 60)['error']);
            }
            $this->assertNull($providers->{$provider}('odds', ['game' => 1], 60)['error']);
            $this->assertStringContainsString('reservada', $providers->{$provider}('odds', ['game' => 8], 0, true)['error']);
            $this->assertSame(3, $providers->quotaSnapshot($provider)['remaining']);

            $calendar = $provider === 'sports' ? app(NflDataService::class) : app(FootballDataService::class);
            $date = now('UTC')->toDateString();
            $this->assertStringContainsString('reservada', $calendar->syncDate($date)['error']);
            $this->assertNull($calendar->syncDate($date, scheduled: true)['error']);
            $this->assertStringContainsString('reservada', $calendar->syncDate(now('UTC')->addDay()->toDateString(), scheduled: true)['error']);

            $this->assertNull($providers->{$provider}('fixtures', ['id' => 1], 0, true, 'closing')['error']);
            $this->assertNull($providers->{$provider}('fixtures', ['id' => 2], 0, true, 'closing')['error']);
            $this->assertSame(0, $providers->quotaSnapshot($provider)['remaining']);
            $this->assertStringContainsString('agotada', $providers->{$provider}('fixtures', ['id' => 3], 0, true, 'closing')['error']);
        }
        Http::assertSentCount(20);

        $this->travel(1)->day();
        $this->assertNull($providers->sports('odds', ['game' => 8], 0, true)['error']);
        Http::assertSentCount(21);
    }

    public function test_public_details_cannot_spend_reserved_quota_but_closing_and_admin_can_proceed(): void
    {
        Queue::fake();
        foreach (['sports', 'football'] as $provider) {
            Cache::put(config('pixelstats.cache_namespace').':quota:'.$provider.':'.now('UTC')->toDateString(), 70, now()->addDay());
        }
        $game = NflGame::factory()->create(['detail_status' => 'ready']);
        $fixture = FootballFixture::factory()->create(['detail_status' => 'ready']);
        $final = NflGame::factory()->create(['status' => 'FT', 'kickoff_at' => now()->subHours(4)]);

        $this->post(route('public.detalle.force-refresh', $game))->assertRedirect();
        $this->post(route('football.refresh', $fixture))->assertRedirect();
        $this->get(route('public.detalle', $game))->assertOk();
        $this->get(route('football.show', $fixture))->assertOk();
        Queue::assertNothingPushed();
        $this->assertSame('ready', $game->refresh()->detail_status);
        $this->assertSame('ready', $fixture->refresh()->detail_status);

        $this->post(route('public.detalle.force-refresh', $final))->assertRedirect();
        Queue::assertPushed(FinalizeNflGame::class, 1);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.retry-calendar', 'football'))->assertRedirect();
        Queue::assertPushed(SyncAdminCalendar::class, 1);
        Http::assertNothingSent();

        Cache::put(config('pixelstats.cache_namespace').':quota:sports:'.now('UTC')->toDateString(), 80, now()->addDay());
        Cache::put(config('pixelstats.cache_namespace').':quota:football:'.now('UTC')->toDateString(), 80, now()->addDay());
        $finalFixture = FootballFixture::factory()->create(['status' => 'FT', 'kickoff_at' => now()->subHours(4)]);
        app(NflDataService::class)->finalData($final);
        app(FootballDataService::class)->refresh($finalFixture);
        Http::assertSentCount(2);
        $this->assertSame(19, app(ProviderClient::class)->quotaSnapshot('sports')['remaining']);
        $this->assertSame(19, app(ProviderClient::class)->quotaSnapshot('football')['remaining']);
    }
}
