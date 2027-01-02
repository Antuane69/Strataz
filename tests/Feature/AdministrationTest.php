<?php

namespace Tests\Feature;

use App\Jobs\FinalizeNflGame;
use App\Jobs\PrepareArchivedAnalysis;
use App\Jobs\PrepareFootballFixture;
use App\Jobs\PrepareNflGame;
use App\Jobs\ReconcileArchivedMatch;
use App\Jobs\ReconcilePendingPortfolioBets;
use App\Jobs\SyncAdminCalendar;
use App\Models\FootballFixture;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Models\User;
use App\Services\FootballAnalysisService;
use App\Services\FootballDataService;
use App\Services\FootballSettlementService;
use App\Services\MatchAnalysisService;
use App\Services\NflDataService;
use App\Services\PickSettlementService;
use App\Services\PlatformMonitor;
use App\Services\ProviderClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'pixelstats.sports.key' => 'private-nfl-key', 'pixelstats.football.key' => 'private-football-key',
            'pixelstats.gemini.key' => 'private-gemini-key', 'pixelstats.tavily.key' => 'private-tavily-key',
            'pixelstats.sports.daily_limit' => 100, 'pixelstats.football.daily_limit' => 100,
            'pixelstats.gemini.daily_limit' => 30,
        ]);
        Http::preventStrayRequests();
    }

    public function test_administration_requires_a_verified_authorized_user_for_reading_and_retrying(): void
    {
        Queue::fake();
        $game = NflGame::factory()->create();
        $retry = route('admin.retry-match', ['league' => 'nfl', 'match' => $game->id]);
        $this->get(route('admin.index'))->assertRedirect(route('login'));
        $this->post($retry)->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin.index'))->assertForbidden();
        $this->post($retry)->assertForbidden();
        $this->post(route('admin.retry-calendar', 'nfl'))->assertForbidden();
        $this->post(route('admin.retry-portfolio'))->assertForbidden();

        $unverified = User::factory()->unverified()->create(['is_admin' => true]);
        $this->actingAs($unverified)->get(route('admin.index'))->assertRedirect(route('verification.notice'));
        $this->post($retry)->assertRedirect(route('verification.notice'));

        $legacyAdmin = User::factory()->create(['es_admin' => true]);
        $this->actingAs($legacyAdmin)->get(route('admin.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/index')->where('auth.canManageContent', true));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_console_grants_verified_accounts_and_revokes_both_legacy_and_current_roles(): void
    {
        $unverified = User::factory()->unverified()->create();
        $this->artisan('pixelstats:admin-access', ['user' => (string) $unverified->id])->assertFailed();
        $this->assertFalse($unverified->refresh()->is_admin);
        $user = User::factory()->create(['es_admin' => true]);
        $this->artisan('pixelstats:admin-access', ['user' => (string) $user->id])->assertSuccessful();
        $this->assertTrue($user->refresh()->is_admin);
        $this->assertTrue($user->es_admin);
        $this->artisan('pixelstats:admin-access', ['user' => (string) $user->id, '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->refresh()->is_admin);
        $this->assertFalse($user->es_admin);
    }

    public function test_dashboard_reads_existing_statuses_quota_and_jobs_without_exposing_credentials_or_calling_apis(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $pending = NflGame::factory()->create(['kickoff_at' => now()->addHours(2), 'status' => 'NS']);
        $partial = NflGame::factory()->create(['detail_status' => 'partial', 'kickoff_at' => now()->addHours(1), 'detail' => ['warnings' => ['odds' => 'Cuotas temporalmente no disponibles.']]]);
        $archived = NflGame::factory()->create(['status' => 'FT', 'kickoff_at' => now()->subHours(8), 'finalized_at' => now(), 'final_snapshot' => ['detail' => []]]);
        $analysis = GameAnalysis::factory()->for($archived)->create();
        GamePick::factory()->for($analysis)->create(['result' => 'unresolved']);
        FootballFixture::factory()->create(['league_id' => config('pixelstats.football.league'), 'kickoff_at' => now()->addHours(3)]);
        Cache::put(config('pixelstats.cache_namespace').':quota:sports:'.now('UTC')->toDateString(), 17, now()->addDay());
        $monitor = app(PlatformMonitor::class);
        $monitor->record('provider', 'sports', 'games', 'success', duration: 110);
        $monitor->record('provider', 'sports', 'odds', 'restricted', 'Información restringida por el plan de API-Sports.', 100);
        $monitor->record('analysis', 'nfl', 'generate', 'error', 'Falló el análisis.', matchId: $partial->id);

        config(['pixelstats.queue_connection' => 'pixelstats', 'queue.connections.pixelstats.connection' => config('database.default')]);
        $payload = json_encode(['displayName' => PrepareNflGame::class, 'data' => ['command' => serialize(new PrepareNflGame($partial->id)), 'secret' => 'PRIVATE_QUEUE_PAYLOAD']]);
        DB::table('jobs')->insert(['queue' => 'pixelstats', 'payload' => $payload, 'attempts' => 0, 'reserved_at' => null, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp]);
        DB::table('failed_jobs')->insert(['uuid' => '00000000-0000-0000-0000-000000000001', 'connection' => 'strataz', 'queue' => 'strataz', 'payload' => $payload, 'exception' => 'PRIVATE_FAILED_EXCEPTION', 'failed_at' => now()]);

        $response = $this->actingAs($admin)->get(route('admin.index', ['sport' => 'nfl', 'state' => 'issues']));
        $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/index')
            ->where('auth.canManageContent', true)
            ->where('overview.nfl.total', 3)
            ->where('overview.nfl.pending_analysis', 2)
            ->where('overview.nfl.pending_settlement', 1)
            ->where('overview.football.total', 1)
            ->where('integrations.0.used', 17)
            ->where('integrations.0.remaining', 83)
            ->where('integrations.0.status', 'restricted')
            ->where('queues.ready', 1)
            ->where('queues.failed', 1)
            ->has('queues.jobs', 2)
            ->where('queues.jobs.0.match_id', $partial->id)
            ->has('analysisFailures', 1)
            ->where('matches.total', 1)
            ->where('matches.data.0.id', $partial->id)
            ->where('matches.data.0.warnings.0.message', 'Cuotas temporalmente no disponibles.'));
        $response->assertDontSee('private-nfl-key')->assertDontSee('PRIVATE_QUEUE_PAYLOAD')->assertDontSee('PRIVATE_FAILED_EXCEPTION');
        $this->get(route('admin.index', ['sport' => 'nfl', 'state' => 'pending-analysis']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('matches.total', 2));
        $this->get(route('admin.index', ['sport' => 'football']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('matches.total', 1));
        Http::assertNothingSent();
    }

    public function test_admin_retries_route_to_appropriate_jobs_and_do_not_duplicate_or_bypass_quotas(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $pregame = NflGame::factory()->create(['kickoff_at' => now()->addHours(3), 'detail_status' => 'error']);
        $final = NflGame::factory()->create(['status' => 'FT', 'kickoff_at' => now()->subHours(8), 'detail_status' => 'partial']);
        $fixture = FootballFixture::factory()->create(['league_id' => config('pixelstats.football.league'), 'status' => 'FT', 'kickoff_at' => now()->subHours(4), 'detail_status' => 'error']);
        $archived = NflGame::factory()->create(['status' => 'FT', 'kickoff_at' => now()->subDay(), 'finalized_at' => now(), 'final_snapshot' => ['detail' => []]]);
        GameAnalysis::factory()->for($archived)->create();
        $missingAnalysis = NflGame::factory()->create(['status' => 'FT', 'kickoff_at' => now()->subDay(), 'finalized_at' => now(), 'final_snapshot' => ['detail' => []]]);
        $blocked = NflGame::factory()->create(['kickoff_at' => now()->addHours(2), 'detail_status' => 'error']);

        $this->actingAs($admin)->post(route('admin.retry-match', ['league' => 'nfl', 'match' => $pregame->id]))->assertRedirect();
        $this->post(route('admin.retry-match', ['league' => 'nfl', 'match' => $pregame->id]))->assertRedirect();
        Queue::assertPushed(PrepareNflGame::class, 1);
        $this->assertSame('queued', $pregame->refresh()->detail_status);
        $this->assertNull($pregame->next_refresh_at);
        $this->post(route('admin.retry-match', ['league' => 'nfl', 'match' => $final->id]))->assertRedirect();
        Queue::assertPushed(FinalizeNflGame::class, fn ($job) => $job->gameId === $final->id);
        $this->post(route('admin.retry-match', ['league' => 'football', 'match' => $fixture->id]))->assertRedirect();
        Queue::assertPushed(PrepareFootballFixture::class, fn ($job) => $job->fixtureId === $fixture->id);
        $this->post(route('admin.retry-calendar', 'football'))->assertRedirect();
        $this->post(route('admin.retry-calendar', 'football'))->assertRedirect();
        Queue::assertPushed(SyncAdminCalendar::class, 1);
        $this->post(route('admin.retry-portfolio'))->assertRedirect();
        Queue::assertPushed(ReconcilePendingPortfolioBets::class, 1);

        Cache::put(config('pixelstats.cache_namespace').':quota:sports:'.now('UTC')->toDateString(), 100, now()->addDay());
        $this->post(route('admin.retry-match', ['league' => 'nfl', 'match' => $blocked->id]))->assertRedirect();
        $this->assertSame('error', $blocked->refresh()->detail_status);
        Queue::assertPushed(PrepareNflGame::class, 1);
        $this->post(route('admin.retry-calendar', 'nfl'))->assertRedirect();
        Queue::assertPushed(SyncAdminCalendar::class, 1);
        $this->post(route('admin.retry-match', ['league' => 'nfl', 'match' => $archived->id]))->assertRedirect();
        Queue::assertPushed(ReconcileArchivedMatch::class, fn ($job) => $job->matchId === $archived->id);
        $this->post(route('admin.retry-match', ['league' => 'nfl', 'match' => $missingAnalysis->id]))->assertRedirect();
        Queue::assertPushed(PrepareArchivedAnalysis::class, fn ($job) => $job->matchId === $missingAnalysis->id);
        $this->assertDatabaseHas('platform_operation_events', ['category' => 'admin', 'actor_id' => $admin->id, 'operation' => 'retry_match', 'match_id' => $archived->id]);
        Http::assertNothingSent();
    }

    public function test_provider_metrics_record_actual_cache_misses_and_prevent_retries_after_quota_runs_out(): void
    {
        config(['pixelstats.gemini.daily_limit' => 1]);
        Http::fake([
            'v1.american-football.api-sports.io/games*' => Http::response(['errors' => [], 'response' => []], 200, ['x-ratelimit-requests-remaining' => '84']),
            'v1.american-football.api-sports.io/standings*' => Http::response(['errors' => ['plan' => 'Restricted'], 'response' => []]),
            'googleapis.com/*' => Http::response(['error' => ['message' => 'Temporary failure']], 503),
        ]);
        $provider = app(ProviderClient::class);
        $provider->sports('games', ['date' => now()->toDateString()], 60);
        $provider->sports('games', ['date' => now()->toDateString()], 60);
        $provider->sports('standings', ['season' => 2026], 60);
        $this->assertDatabaseHas('platform_operation_events', ['category' => 'provider', 'source' => 'sports', 'operation' => 'games', 'status' => 'success']);
        $this->assertDatabaseHas('platform_operation_events', ['category' => 'provider', 'source' => 'sports', 'operation' => 'standings', 'status' => 'restricted']);
        $this->assertDatabaseCount('platform_operation_events', 2);
        $this->assertSame(84, $provider->quotaSnapshot('sports')['reported_remaining']);

        try {
            $provider->generate('Analyze', [], ['type' => 'object']);
            $this->fail('Expected unavailable Gemini to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Gemini no pudo generar el análisis.', $exception->getMessage());
        }
        $this->assertSame(0, $provider->quotaSnapshot('gemini')['remaining']);
        $this->assertDatabaseHas('platform_operation_events', ['source' => 'gemini', 'status' => 'error']);
        Http::assertSentCount(3);
    }

    public function test_calendar_retry_uses_the_supported_window_and_records_partial_result(): void
    {
        config(['pixelstats.sports.date_window' => 1]);
        $nfl = $this->mock(NflDataService::class);
        foreach ([-1, 0, 1] as $offset) {
            $nfl->shouldReceive('syncDate')->once()->with(now('UTC')->addDays($offset)->toDateString(), 0, true)
                ->andReturn(['error' => $offset === 1 ? 'Cuota agotada.' : null]);
        }
        $football = $this->mock(FootballDataService::class);
        $football->shouldNotReceive('syncDate');
        (new SyncAdminCalendar('nfl'))->handle($nfl, $football, app(PlatformMonitor::class));
        $this->assertDatabaseHas('platform_operation_events', ['category' => 'calendar', 'source' => 'nfl', 'status' => 'partial', 'message' => '2 de 3 fechas sincronizadas.']);
        Http::assertNothingSent();
    }

    public function test_analysis_failure_is_recorded_with_match_identity_and_safe_message(): void
    {
        $game = NflGame::factory()->create(['kickoff_at' => now()->addHours(3)]);
        $provider = $this->mock(ProviderClient::class);
        $provider->shouldReceive('search')->andReturn(['data' => [], 'error' => null]);
        $provider->shouldReceive('generate')->once()->andThrow(new RuntimeException('PRIVATE_PROVIDER_RESPONSE'));
        try {
            app(MatchAnalysisService::class)->generate($game, []);
            $this->fail('Expected generation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('PRIVATE_PROVIDER_RESPONSE', $exception->getMessage());
        }
        $this->assertDatabaseHas('platform_operation_events', ['category' => 'analysis', 'source' => 'nfl', 'match_id' => $game->id, 'status' => 'error', 'message' => 'La generación o validación del análisis falló.']);
        $this->assertDatabaseMissing('platform_operation_events', ['message' => 'PRIVATE_PROVIDER_RESPONSE']);
    }

    public function test_archived_match_retry_reconciles_pending_picks_without_changing_final_snapshot(): void
    {
        $snapshot = ['detail' => [], 'confirmed_at' => now()->toIso8601String()];
        $game = NflGame::factory()->create([
            'status' => 'FT', 'kickoff_at' => now()->subDay(), 'finalized_at' => now(), 'final_snapshot' => $snapshot,
            'scores' => ['home' => ['total' => 28], 'away' => ['total' => 17]],
        ]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $pending = GamePick::factory()->for($analysis)->create(['result' => 'pending', 'market' => 'moneyline', 'selection' => 'home']);
        $resolved = GamePick::factory()->for($analysis)->create(['result' => 'lost', 'settled_at' => now()]);
        $bet = PersonalBet::factory()->create(['nfl_pick_id' => $pending->id, 'odds' => '1.80', 'stake_cents' => 10000]);
        (new ReconcileArchivedMatch('nfl', $game->id))->handle(app(PickSettlementService::class), app(FootballSettlementService::class), app(PlatformMonitor::class));
        $this->assertSame('won', $pending->refresh()->result);
        $this->assertSame('lost', $resolved->refresh()->result);
        $this->assertSame('won', $bet->refresh()->status);
        $this->assertSame(18000, $bet->return_cents);
        $this->assertSame($snapshot, $game->refresh()->final_snapshot);
        Http::assertNothingSent();
    }

    public function test_missing_archived_analysis_uses_saved_pregame_odds_and_is_settled_once(): void
    {
        $kickoff = now()->subHours(8);
        $quote = ['id' => hash('sha256', 'archived-moneyline'), 'market' => 'moneyline', 'selection' => 'home', 'line' => null,
            'odds' => 1.90, 'bookmaker' => 'Fixture', 'observed_at' => $kickoff->subHour()->toIso8601String()];
        $snapshot = ['detail' => ['odds' => ['markets' => [$quote], 'player' => []]]];
        $game = NflGame::factory()->create(['status' => 'FT', 'kickoff_at' => $kickoff, 'finalized_at' => now(),
            'scores' => ['home' => ['total' => 28], 'away' => ['total' => 17]], 'final_snapshot' => $snapshot]);
        $provider = $this->mock(ProviderClient::class);
        $provider->shouldReceive('search')->andReturn(['data' => [], 'error' => null]);
        $provider->shouldReceive('generate')->once()->andReturn([
            'headline' => 'Análisis retrospectivo', 'summary' => 'Cuota archivada.', 'factors' => [], 'risks' => [], 'context' => [], 'comparisons' => [], 'recent_games' => [],
            'picks' => [['candidate_id' => $quote['id'], 'reasoning' => 'Evidencia previa.', 'risk' => 'Variabilidad.', 'source_refs' => ['sports']]], 'parlay' => null,
        ]);
        $job = new PrepareArchivedAnalysis('nfl', $game->id);
        $job->handle(app(MatchAnalysisService::class), app(FootballAnalysisService::class), app(PickSettlementService::class), app(FootballSettlementService::class));
        $job->handle(app(MatchAnalysisService::class), app(FootballAnalysisService::class), app(PickSettlementService::class), app(FootballSettlementService::class));
        $this->assertSame(1, $game->analyses()->count());
        $this->assertSame('retrospective', $game->latestAnalysis()->first()->content['mode']);
        $this->assertSame('won', $game->latestAnalysis()->first()->picks()->first()->result);
        $this->assertEquals($snapshot, $game->refresh()->final_snapshot);
        Http::assertNothingSent();
    }
}
