<?php

namespace Tests\Feature;

use App\Jobs\FinalizeNflGame;
use App\Jobs\PrepareNflGame;
use App\Models\FootballFixture;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Services\MarketEstimateService;
use App\Services\NflDataService;
use App\Services\PickSettlementService;
use App\Services\ProviderClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NflPlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        config([
            'pixelstats.sports.key' => 'sports-test', 'pixelstats.tavily.key' => 'tavily-test',
            'pixelstats.gemini.key' => 'gemini-test', 'pixelstats.queue_connection' => 'sync',
        ]);
        Http::preventStrayRequests();
    }

    public function test_calendar_is_imported_once_and_presents_only_real_nfl_matches(): void
    {
        $game = $this->gamePayload(100);
        $otherLeague = $this->gamePayload(101);
        $otherLeague['league']['id'] = 2;
        Http::fake(['v1.american-football.api-sports.io/games*' => Http::response(['errors' => [], 'response' => [$game, $otherLeague]], 200)]);

        $this->get(route('home', ['date' => now()->toDateString()]), ['X-PixelStats-Timezone' => 'UTC'])
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('welcome')->has('matches', 1)
            ->where('matches.0.home.name', 'Detroit Lions')->where('matches.0.away.name', 'New York Giants'));
        $this->get(route('home'))->assertOk();

        $this->assertDatabaseCount('nfl_games', 1);
        $this->assertDatabaseCount('nfl_teams', 2);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-apisports-key', 'sports-test')
            && str_contains($request->url(), 'date=') && ! str_contains($request->url(), 'season='));
    }

    public function test_home_defaults_to_both_sports_and_nfl_menu_filter_selects_only_nfl(): void
    {
        Http::fake(['v1.american-football.api-sports.io/games*' => Http::response(['errors' => [], 'response' => []])]);

        $nflGame = NflGame::factory()->create(['kickoff_at' => now()->addHours(2)]);
        $footballFixture = FootballFixture::factory()->create([
            'league_id' => config('pixelstats.football.league'),
            'kickoff_at' => now()->addHours(3),
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('welcome')
                ->where('selectedSport', 'both')
                ->has('matches', 1)
                ->where('matches.0.id', $nflGame->id)
                ->has('footballSummary.matches', 1)
                ->where('footballSummary.matches.0.id', $footballFixture->id),
            );

        $this->get(route('home', ['sport' => 'nfl']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('welcome')
                ->where('selectedSport', 'nfl')
                ->has('matches', 1)
                ->where('matches.0.id', $nflGame->id),
            );
    }

    public function test_gemini_temporarily_unavailable_is_retried(): void
    {
        Http::fake([
            'googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Temporary overload']], 503)
                ->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"ok":true}']]]]]]),
        ]);

        $result = app(ProviderClient::class)->generate('Instrucciones', [], ['type' => 'object']);

        $this->assertSame(['ok' => true], $result);
        Http::assertSentCount(2);
    }

    public function test_sync_queues_unvisited_upcoming_games_for_pregame_analysis(): void
    {
        Queue::fake();
        Http::fake(['v1.american-football.api-sports.io/games*' => Http::response(['errors' => [], 'response' => []])]);
        $game = NflGame::factory()->create(['kickoff_at' => now()->addHours(6), 'status' => 'NS']);

        $this->artisan('pixelstats:sync')->assertSuccessful();

        Queue::assertPushed(PrepareNflGame::class, fn (PrepareNflGame $job): bool => $job->gameId === $game->id);
        $this->assertNotNull($game->refresh()->detail_requested_at);
    }

    public function test_calendar_ignores_historical_date_filters_and_displays_only_the_next_week(): void
    {
        Http::fake(['v1.american-football.api-sports.io/games*' => Http::response(['errors' => [], 'response' => []])]);
        $today = NflGame::factory()->create(['kickoff_at' => now()->addHour()]);
        $upcoming = NflGame::factory()->create(['kickoff_at' => now()->addDays(7)]);
        NflGame::factory()->create(['kickoff_at' => now()->addDays(8)]);
        NflGame::factory()->create(['kickoff_at' => now()->subDays(2)]);

        $this->get(route('home', ['date' => '2024-01-01']), ['X-PixelStats-Timezone' => 'UTC'])
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('matches', 1)->has('upcoming', 1)->has('previousMatches', 0)
            ->where('matches.0.id', $today->id)->where('upcoming.0.id', $upcoming->id));

        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '2024-01-01'));
    }

    public function test_previous_week_displays_saved_final_games_in_the_users_timezone_without_extra_api_requests(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 11, 3)->setTime(12, 0));
        $timezone = 'America/New_York';
        $start = now($timezone)->toImmutable()->startOfDay();
        $weekStart = $start->subDays(7)->utc();
        $todayStart = $start->utc();

        Http::fake(['v1.american-football.api-sports.io/games*' => Http::response(['errors' => [], 'response' => []])]);

        $this->get(route('home'), ['X-PixelStats-Timezone' => $timezone])->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('previousMatches', 0));
        Http::assertSentCount(2);

        $oldest = NflGame::factory()->create(['kickoff_at' => $weekStart, 'status' => 'FT', 'finalized_at' => now()]);
        $recent = NflGame::factory()->create([
            'kickoff_at' => $todayStart->subMinute(), 'status' => 'AOT', 'finalized_at' => now(),
            'scores' => ['home' => ['total' => 27], 'away' => ['total' => 24]],
        ]);
        GameAnalysis::factory()->for($recent)->create();

        $today = NflGame::factory()->create(['kickoff_at' => $todayStart, 'status' => 'FT']);
        NflGame::factory()->create(['kickoff_at' => $weekStart->subSecond(), 'status' => 'FT', 'finalized_at' => now()]);
        NflGame::factory()->create(['kickoff_at' => $todayStart->subDay(), 'status' => 'FT']);
        NflGame::factory()->create(['kickoff_at' => $todayStart->subDay(), 'status' => 'NS']);
        NflGame::factory()->create(['kickoff_at' => $todayStart->subDay(), 'status' => 'LIVE']);
        NflGame::factory()->create(['kickoff_at' => $todayStart->subDay(), 'status' => 'CANC']);

        $this->get(route('home'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('timezone', $timezone)
                ->has('matches', 1)->where('matches.0.id', $today->id)
                ->has('previousMatches', 2)
                ->where('previousMatches.0.id', $recent->id)
                ->where('previousMatches.0.home.name', $recent->homeTeam->name)
                ->where('previousMatches.0.away.name', $recent->awayTeam->name)
                ->where('previousMatches.0.scores.home.total', 27)
                ->where('previousMatches.0.scores.away.total', 24)
                ->where('previousMatches.0.analysisAvailable', true)
                ->where('previousMatches.1.id', $oldest->id));

        Http::assertSentCount(2);
    }

    public function test_summary_remembers_the_browser_timezone_on_the_clean_url_and_updates_when_it_changes(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 29)->setTime(2, 0));
        Http::fake(['v1.american-football.api-sports.io/games*' => Http::response(['errors' => [], 'response' => []])]);

        $localToday = NflGame::factory()->create(['kickoff_at' => now()->subHours(3), 'status' => 'Q4']);
        $localTomorrow = NflGame::factory()->create(['kickoff_at' => now()->addHours(5)]);

        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->url('/')->where('timezone', 'UTC')->where('today', '2026-12-29'));

        $this->get(route('home'), ['X-PixelStats-Timezone' => 'America/Mexico_City'])->assertOk()
            ->assertSessionHas('pixelstats.timezone', 'America/Mexico_City')
            ->assertInertia(fn (Assert $page) => $page->url('/')->where('timezone', 'America/Mexico_City')
                ->where('today', '2026-12-28')->has('matches', 1)->where('matches.0.id', $localToday->id)
                ->has('upcoming', 1)->where('upcoming.0.id', $localTomorrow->id));

        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->url('/')->where('timezone', 'America/Mexico_City')->where('today', '2026-12-28')
            ->where('matches.0.id', $localToday->id));

        $this->get(route('home'), ['X-PixelStats-Timezone' => 'Asia/Calcutta'])->assertOk()
            ->assertSessionHas('pixelstats.timezone', 'Asia/Calcutta')
            ->assertInertia(fn (Assert $page) => $page->url('/')->where('timezone', 'Asia/Calcutta')
                ->where('today', '2026-12-29')->has('matches', 2)->where('matches.0.id', $localToday->id)
                ->where('matches.1.id', $localTomorrow->id));
    }

    public function test_legacy_timezone_urls_redirect_without_losing_the_timezone_or_accepting_invalid_values(): void
    {
        Http::fake(['v1.american-football.api-sports.io/games*' => Http::response(['errors' => [], 'response' => []])]);

        $this->get(route('home', ['timezone' => 'America/Mexico_City']))
            ->assertRedirect(route('home'))->assertSessionHas('pixelstats.timezone', 'America/Mexico_City');
        Http::assertNothingSent();

        $this->get(route('home', ['timezone' => ['invalid']]))
            ->assertRedirect(route('home'))->assertSessionHas('pixelstats.timezone', 'America/Mexico_City');

        $this->get(route('home'), ['X-PixelStats-Timezone' => 'invalid/timezone'])->assertOk()
            ->assertSessionHas('pixelstats.timezone', 'America/Mexico_City')
            ->assertInertia(fn (Assert $page) => $page->url('/')->where('timezone', 'America/Mexico_City'));

        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->url('/')->where('timezone', 'America/Mexico_City'));
    }

    public function test_scheduled_finalization_archives_unviewed_games_and_settles_published_picks_once(): void
    {
        $game = NflGame::factory()->create([
            'external_id' => 100, 'kickoff_at' => now()->subHours(9), 'status' => 'Q4',
            'calendar_updated_at' => now()->subHour(),
        ]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $winner = GamePick::factory()->for($analysis)->create();
        $personal = PersonalBet::factory()->create(['nfl_pick_id' => $winner->id, 'stake_cents' => 10000, 'odds' => '2.35']);
        $loser = GamePick::factory()->for($analysis)->create(['selection' => 'away']);
        $parlay = GamePick::factory()->for($analysis)->create(['type' => 'parlay', 'market' => 'parlay', 'legs' => [
            ['market' => 'moneyline', 'selection' => 'home'], ['market' => 'total', 'selection' => 'over', 'line' => 40],
        ]]);
        $retrospective = GamePick::factory()->for(GameAnalysis::factory()->for($game)->create(['generated_at' => now()]))->create(['result' => 'retrospective']);
        $this->fakeFinalGame($game);

        $this->artisan('pixelstats:sync')->assertSuccessful();
        $game->refresh();
        $this->assertNotNull($game->finalized_at);
        $this->assertSame('ready', $game->final_sync_status);
        $this->assertNotNull($game->final_sync_attempted_at);
        $this->assertSame(27, data_get($game->final_snapshot, 'game.scores.home.total'));
        $this->assertSame('Anotador', data_get($game->final_snapshot, 'detail.scoring.home.0.player'));
        $this->assertSame(350, data_get($game->final_snapshot, 'detail.game_stats.0.home'));
        $this->assertSame('won', $winner->refresh()->result);
        $this->assertSame('won', $personal->refresh()->status);
        $this->assertSame(23500, $personal->return_cents);
        $this->assertSame('lost', $loser->refresh()->result);
        $this->assertSame('won', $parlay->refresh()->result);
        $this->assertNotNull($winner->settled_at);
        $this->assertSame('won', $retrospective->refresh()->result);
        $this->assertSame('pregame', $game->post_match_review['mode']);
        $this->assertSame(2, $game->post_match_review['counts']['won']);
        $this->assertSame(1, $game->post_match_review['counts']['lost']);

        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('matches', 0)->has('previousMatches', 1)->where('previousMatches.0.id', $game->id)
            ->where('previousMatches.0.scores.home.total', 27));
        $calls = count(Http::recorded());
        $this->get(route('public.detalle', $game))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('game.archived', true)->where('game.autoRefresh', false)->where('detail.scoring.home.0.player', 'Anotador'));
        $this->post(route('public.detalle.force-refresh', $game))->assertRedirect();
        FinalizeNflGame::dispatchSync($game->id);
        Http::assertSentCount($calls);
        $this->assertSame('won', $winner->refresh()->result);
    }

    public function test_failed_final_calendar_request_preserves_saved_data_and_does_not_settle_picks(): void
    {
        $game = NflGame::factory()->create([
            'kickoff_at' => now()->subDay(), 'status' => 'FT',
            'scores' => ['home' => ['total' => 21], 'away' => ['total' => 14]],
            'detail' => ['game_stats' => [['label' => 'Yardas totales', 'home' => 300, 'away' => 250]]],
        ]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $pick = GamePick::factory()->for($analysis)->create();
        Http::fake(['v1.american-football.api-sports.io/games*' => Http::response([], 503)]);

        FinalizeNflGame::dispatchSync($game->id);

        $this->assertSame('error', $game->refresh()->final_sync_status);
        $this->assertNotNull($game->final_sync_attempted_at);
        $this->assertNull($game->finalized_at);
        $this->assertSame(300, data_get($game->detail, 'game_stats.0.home'));
        $this->assertNotEmpty(data_get($game->detail, 'warnings.final_calendar'));
        $this->assertSame('pending', $pick->refresh()->result);
        $this->assertNull($pick->settled_at);
        Http::assertSentCount(1);
    }

    public function test_incomplete_finalization_is_retried_without_settling_picks_or_publishing_the_archive(): void
    {
        $game = NflGame::factory()->create([
            'external_id' => 100, 'kickoff_at' => now()->subDay(), 'status' => 'FT',
            'calendar_updated_at' => now()->subHour(),
        ]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $pick = GamePick::factory()->for($analysis)->create();
        $complete = false;
        $this->fakeFinalGame($game, function () use (&$complete): bool {
            return $complete;
        });

        FinalizeNflGame::dispatchSync($game->id);
        $this->assertSame('partial', $game->refresh()->final_sync_status);
        $this->assertNull($game->final_snapshot);
        $this->assertNull($pick->refresh()->settled_at);
        $this->assertSame('pending', $pick->result);
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('previousMatches', 0));

        $this->travel(31)->minutes();
        $complete = true;
        $this->artisan('pixelstats:sync')->assertSuccessful();
        $this->assertSame('ready', $game->refresh()->final_sync_status);
        $this->assertSame('won', $pick->refresh()->result);
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('previousMatches', 1));
    }

    public function test_finalization_retries_missing_player_statistics_and_archives_player_pick_results(): void
    {
        $game = NflGame::factory()->create(['external_id' => 100, 'kickoff_at' => now()->subHours(8), 'status' => 'FT', 'calendar_updated_at' => now()->subHour()]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $leg = ['market' => 'Yardas terrestres', 'selection' => 'over', 'line' => 50.5, 'player_name' => 'Anotador'];
        $pick = GamePick::factory()->for($analysis)->create([...collect($leg)->except('player_name')->all(), 'legs' => [$leg]]);
        $bet = PersonalBet::factory()->create(['nfl_pick_id' => $pick->id, 'stake_cents' => 10000, 'odds' => '1.80']);
        $playersAvailable = false;
        $this->fakeFinalGame($game, null, function () use (&$playersAvailable, $game): array {
            if (! $playersAvailable) {
                return [];
            }

            $players = fn (int $id, string $name): array => [['name' => 'Rushing', 'players' => [
                ['player' => ['id' => $id, 'name' => $name], 'statistics' => [['name' => 'yards', 'value' => '70']]],
            ]]];

            return [
                ['team' => ['id' => $game->homeTeam->external_id], 'groups' => $players(1, 'Anotador')],
                ['team' => ['id' => $game->awayTeam->external_id], 'groups' => $players(2, 'Rival')],
            ];
        });

        FinalizeNflGame::dispatchSync($game->id);
        $this->assertSame('partial', $game->refresh()->final_sync_status);
        $this->assertNotEmpty($game->detail['warnings']['player_stats']);
        $this->assertNull($game->finalized_at);
        $this->assertSame('pending', $pick->refresh()->result);

        $playersAvailable = true;
        FinalizeNflGame::dispatchSync($game->id);
        $this->assertSame('ready', $game->refresh()->final_sync_status, json_encode($game->detail['warnings'] ?? []));
        $this->assertSame('70', data_get($game->final_snapshot, 'detail.player_stats.0.stats.rushing.yards'));
        $this->assertSame('won', $pick->refresh()->result);
        $this->assertSame('won', $bet->refresh()->status);
    }

    public function test_finalization_fetches_player_statistics_for_custom_parlay_without_player_recommendations(): void
    {
        $game = NflGame::factory()->create([
            'external_id' => 100, 'kickoff_at' => now()->subHours(8), 'status' => 'FT', 'calendar_updated_at' => now()->subHour(),
        ]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        GamePick::factory()->for($analysis)->create(['market' => 'moneyline', 'selection' => 'home', 'legs' => [['market' => 'moneyline', 'selection' => 'home']]]);
        $reference = ['league' => 'nfl', 'match_id' => $game->id, 'match' => ['kickoff_at' => $game->kickoff_at->toIso8601String()]];
        $bet = PersonalBet::factory()->create(['type' => 'parlay', 'stake_cents' => 10000, 'odds' => '2.50', 'custom_parlay_snapshot' => ['legs' => [
            [...$reference, 'market' => 'Yardas terrestres', 'selection' => 'over', 'line' => 50.5, 'player_name' => 'Anotador'],
            [...$reference, 'market' => 'moneyline', 'selection' => 'home'],
        ]]]);
        DB::table('personal_bet_parlay_matches')->insert(['personal_bet_id' => $bet->id, 'league' => 'nfl', 'match_id' => $game->id]);
        $this->fakeFinalGame($game, null, fn (): array => [
            ['team' => ['id' => $game->homeTeam->external_id], 'groups' => [['name' => 'Rushing', 'players' => [
                ['player' => ['id' => 1, 'name' => 'Anotador'], 'statistics' => [['name' => 'yards', 'value' => '70']]],
            ]]]],
            ['team' => ['id' => $game->awayTeam->external_id], 'groups' => [['name' => 'Rushing', 'players' => [
                ['player' => ['id' => 2, 'name' => 'Rival'], 'statistics' => [['name' => 'yards', 'value' => '25']]],
            ]]]],
        ]);

        FinalizeNflGame::dispatchSync($game->id);
        $this->assertNotNull($game->refresh()->finalized_at, json_encode($game->detail['warnings'] ?? []));
        $this->assertSame('70', data_get($game->final_snapshot, 'detail.player_stats.0.stats.rushing.yards'));
        $this->assertSame('won', $bet->refresh()->status);
        $this->assertSame(25000, $bet->return_cents);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'games/statistics/players'));
    }

    private function fakeFinalGame(NflGame $game, ?callable $isComplete = null, ?callable $playerStats = null): void
    {
        $row = $this->gamePayload($game->external_id);
        $row['game']['date']['timestamp'] = $game->kickoff_at->timestamp;
        $row['game']['status'] = ['short' => 'FT', 'long' => 'Finished'];
        $row['teams']['home']['id'] = $game->homeTeam->external_id;
        $row['teams']['away']['id'] = $game->awayTeam->external_id;
        $row['scores'] = ['home' => ['total' => 27], 'away' => ['total' => 24]];
        Http::fake(function (Request $request) use ($row, $isComplete, $playerStats) {
            $url = $request->url();
            $complete = $isComplete === null || $isComplete();
            $data = match (true) {
                str_contains($url, '/games?id=') => [$row],
                str_contains($url, '/games/statistics/teams?') => $complete ? [
                    ['team' => ['id' => $row['teams']['home']['id']], 'statistics' => ['yards' => ['total' => 350]]],
                    ['team' => ['id' => $row['teams']['away']['id']], 'statistics' => ['yards' => ['total' => 300]]],
                ] : [],
                str_contains($url, '/games/events?') => [
                    ['team' => ['id' => $row['teams']['home']['id']], 'type' => 'TD', 'player' => ['name' => 'Anotador'], 'score' => ['home' => 27, 'away' => 24]],
                ],
                str_contains($url, '/games/statistics/players?') && $playerStats !== null => $playerStats(),
                str_contains($url, '/games?') && str_contains($url, 'date=') => [],
                default => throw new \RuntimeException('Unexpected finalization request: '.$url),
            };

            return Http::response(['errors' => [], 'response' => $data]);
        });
    }

    public function test_detail_research_validates_market_references_and_reuses_published_analysis(): void
    {
        $game = NflGame::factory()->create(['external_id' => 100, 'kickoff_at' => now()->addHours(4)]);
        $game->homeTeam->update(['external_id' => 7, 'name' => 'Detroit Lions']);
        $game->awayTeam->update(['external_id' => 4, 'name' => 'New York Giants']);
        $winnerId = hash('sha256', 'moneyline|home|');
        $totalId = hash('sha256', 'total|over|42.5');
        $parlayTotalId = hash('sha256', 'total|over|44.5');
        $spreadId = hash('sha256', 'spread|home|-3.5');
        $response = [
            'headline' => 'Ventaja local', 'summary' => 'Conclusión basada en fuentes.',
            'factors' => ['Forma y localía'], 'risks' => ['Variación de rendimiento'],
            'context' => [['title' => 'Lesiones', 'text' => 'Reporte publicado.', 'source_refs' => ['web-1']]],
            'comparisons' => [['label' => 'Puntos', 'home' => '24', 'away' => '21', 'period' => 'Últimos partidos', 'source_refs' => ['web-1']]],
            'recent_games' => [],
            'picks' => [
                ['candidate_id' => $winnerId, 'reasoning' => 'Ventaja local', 'risk' => 'Riesgo', 'source_refs' => ['sports'], 'odds' => 999],
                ['candidate_id' => $spreadId, 'reasoning' => 'Línea observada', 'risk' => 'Riesgo', 'source_refs' => ['sports']],
                ['candidate_id' => $totalId, 'reasoning' => 'Ritmo observado', 'risk' => 'Riesgo', 'source_refs' => ['web-1']],
            ],
            'parlay' => ['candidate_ids' => [$winnerId, $parlayTotalId], 'reasoning' => 'Combinación con una línea distinta del pick individual', 'risk' => 'Correlación', 'source_refs' => ['sports', 'web-1']],
        ];

        Http::fake(function (Request $request) use ($response) {
            $url = $request->url();
            if (str_contains($url, 'tavily.com')) {
                return Http::response(['results' => [['url' => 'https://example.com/nfl', 'title' => 'Parte de equipo', 'content' => 'Contexto verificable.']]]);
            }
            if (str_contains($url, 'googleapis.com')) {
                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($response)]]]]]]);
            }
            if (str_contains($url, '/odds?')) {
                $odds = $this->oddsPayload();
                $odds['bookmakers'][0]['bets'][2]['values'][] = ['value' => 'Over 44.5', 'odd' => '1.95'];

                return Http::response(['errors' => [], 'response' => [$odds]]);
            }
            if (str_contains($url, 'season=')) {
                return Http::response(['errors' => ['plan' => 'Restricted'], 'response' => []]);
            }
            if (str_contains($url, 'date=')) {
                return Http::response(['errors' => [], 'response' => [$this->gamePayload(100)]]);
            }

            return Http::response(['errors' => [], 'response' => []]);
        });

        $this->get(route('public.detalle', $game))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('public/detalle/page')->has('analysis.picks', 4)
                ->where('analysis.marketDataAvailable', true)
                ->where('analysis.picks.0.odds', 1.85)->where('analysis.picks.3.type', 'parlay')
                ->where('analysis.picks.3.odds', null)->where('analysis.picks.3.approximate_odds', 3.61)
                ->where('analysis.picks.2.line', 42.5)->where('analysis.picks.3.legs.1.id', $parlayTotalId)
                ->has('analysis.sources', 2)->missing('history'));
        $calls = count(Http::recorded());
        $this->get(route('public.detalle', $game))->assertOk();
        Http::assertSentCount($calls);
        $this->assertDatabaseCount('game_analyses', 1);
        $this->assertDatabaseCount('game_picks', 4);

        $game->refresh()->update(['status' => 'FT', 'scores' => ['home' => ['total' => 28], 'away' => ['total' => 17]]]);
        app(PickSettlementService::class)->settle($game->refresh());
        $this->assertDatabaseCount('game_picks', 4);
        $this->assertSame(4, GamePick::where('result', 'won')->count());
        $summary = app(PickSettlementService::class)->summary();
        $this->assertSame(4, $summary['all']['won']);
        $this->assertSame(3, $summary['all']['quoted']);
    }

    public function test_started_game_is_not_sent_to_gemini_or_tavily(): void
    {
        $game = NflGame::factory()->create(['status' => 'Q1', 'kickoff_at' => now()->subHour(), 'external_id' => 100]);
        GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        Http::fake(['v1.american-football.api-sports.io/*' => Http::response(['errors' => [], 'response' => []])]);

        PrepareNflGame::dispatchSync($game->id);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'googleapis.com') || str_contains($request->url(), 'tavily.com'));
        $this->assertDatabaseCount('game_analyses', 1);
        $this->assertNotNull($game->refresh()->detail_updated_at);
    }

    public function test_first_live_view_reconstructs_picks_from_pre_match_quotes_and_counts_them_as_pending(): void
    {
        $game = NflGame::factory()->create(['status' => 'Q2', 'kickoff_at' => now()->subHour()]);
        $game->update(['detail' => ['schema_version' => 1], 'next_refresh_at' => now()->addMinutes(30)]);
        GameAnalysis::factory()->for($game)->create(['content' => ['mode' => 'context_only']]);
        $response = [
            'headline' => 'Contexto del partido', 'summary' => 'Información disponible.', 'factors' => [], 'risks' => [],
            'context' => [['title' => 'Reporte', 'text' => 'Información del equipo', 'source_refs' => ['web-1']]],
            'comparisons' => [], 'recent_games' => [[
                'team' => $game->homeTeam->name, 'date' => $game->kickoff_at->subDays(2)->toDateString(),
                'opponent' => $game->awayTeam->name, 'points_for' => 24, 'points_against' => 17, 'source_refs' => ['web-1'],
            ]],
            'picks' => [['candidate_id' => hash('sha256', 'moneyline|home|'), 'reasoning' => 'Selección previa', 'risk' => 'Riesgo', 'source_refs' => ['sports']]],
            'parlay' => null,
        ];
        Http::fake(function (Request $request) use ($response) {
            if (str_contains($request->url(), 'tavily.com')) {
                return Http::response(['results' => [['url' => 'https://example.com/report', 'title' => 'Reporte', 'content' => 'Información.', 'published_date' => now()->subDays(2)->toDateString()]]]);
            }
            if (str_contains($request->url(), 'googleapis.com')) {
                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($response)]]]]]]);
            }
            if (str_contains($request->url(), '/odds?')) {
                $odds = $this->oddsPayload();
                $odds['update'] = now()->subHours(2)->toIso8601String();

                return Http::response(['errors' => [], 'response' => [$odds]]);
            }

            return Http::response(['errors' => [], 'response' => []]);
        });

        PrepareNflGame::dispatchSync($game->id);
        $analysis = $game->latestAnalysis()->firstOrFail();
        $this->assertSame('retrospective', $analysis->content['mode']);
        $this->assertSame('home', $analysis->content['recent_games'][0]['team']);
        $this->assertDatabaseCount('game_picks', 4);
        $this->assertSame(4, GamePick::where('result', 'retrospective')->count());
        $summary = app(PickSettlementService::class)->summary()['all'];
        $this->assertSame(4, $summary['total']);
        $this->assertSame(4, $summary['pending']);
        $this->assertSame(4, $summary['retrospective']);
        $this->assertNull($summary['accuracy']);
        $this->assertCount(2, $analysis->sources);

        $calls = count(Http::recorded());
        PrepareNflGame::dispatchSync($game->id);
        Http::assertSentCount($calls);
        $this->assertDatabaseCount('game_analyses', 2);
    }

    public function test_scoring_events_are_grouped_by_team_and_reuse_one_cached_request(): void
    {
        $game = NflGame::factory()->create(['status' => 'Q2', 'kickoff_at' => now()->subHour()]);
        $home = $game->homeTeam->external_id;
        $away = $game->awayTeam->external_id;
        Http::fake(function (Request $request) use ($home, $away) {
            if (str_contains($request->url(), 'games/events')) {
                return Http::response(['errors' => [], 'response' => [
                    ['quarter' => 'First', 'minute' => '9:00', 'team' => ['id' => $home], 'player' => ['name' => 'Jugador A'], 'type' => 'TD', 'score' => ['home' => 7, 'away' => 0]],
                    ['quarter' => 'First', 'minute' => '6:00', 'team' => ['id' => $away], 'player' => ['name' => 'Jugador B'], 'type' => 'FG', 'score' => ['home' => 7, 'away' => 3]],
                    ['quarter' => 'Second', 'minute' => '9:00', 'team' => ['id' => $home], 'type' => 'SAF', 'comment' => 'Safety', 'score' => ['home' => 9, 'away' => 3]],
                ]]);
            }

            return Http::response(['errors' => [], 'response' => []]);
        });

        $data = app(NflDataService::class);
        $detail = $data->detail($game);
        $this->assertSame('Jugador A', $detail['scoring']['home'][0]['player']);
        $this->assertSame(7, $detail['scoring']['home'][0]['points']);
        $this->assertSame(2, $detail['scoring']['home'][1]['points']);
        $this->assertSame('FG', $detail['scoring']['away'][0]['type']);
        $game->update(['detail' => $detail]);
        $data->detail($game);
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'games/events')));
    }

    public function test_markets_rank_by_consensus_and_show_a_shortlist(): void
    {
        $data = app(NflDataService::class);
        $quotes = $data->odds([['update' => now()->toIso8601String(), 'bookmakers' => [
            ['id' => 1, 'name' => 'A', 'bets' => [['name' => 'Home/Away', 'values' => [['value' => 'Home', 'odd' => 1.7], ['value' => 'Away', 'odd' => 2.2]]]]],
            ['id' => 2, 'name' => 'B', 'bets' => [['name' => 'Home/Away', 'values' => [['value' => 'Home', 'odd' => 1.85], ['value' => 'Away', 'odd' => 2.0]]]]],
        ]]]);
        $ranked = $data->publicDetail(['odds' => $quotes]);
        $this->assertCount(1, $ranked['odds']['markets']);
        $this->assertSame('market', $ranked['odds']['markets'][0]['ranking']['method']);
        $this->assertSame(2, $ranked['odds']['markets'][0]['market_estimate']['bookmakers']);
        $this->assertSame('home', $ranked['odds']['markets'][0]['selection']);

        $many = array_map(fn (int $line): array => ['market' => 'total', 'selection' => 'over', 'line' => $line, 'odds' => 1.5 + $line / 100], range(40, 49));
        $shortlist = $data->publicDetail(['odds' => ['markets' => $many, 'player' => []]]);
        $this->assertCount(3, $shortlist['odds']['markets']);
        $this->assertSame(40, $shortlist['odds']['markets'][0]['line']);
    }

    public function test_probability_priority_keeps_the_recommended_spread_and_avoids_opposing_player_props(): void
    {
        $quote = fn (string $market, string $selection, ?float $line, float $odds, float $probability, float $return): array => [
            'id' => hash('sha256', $market.'|'.$selection.'|'.$line), 'market' => $market, 'selection' => $selection,
            'line' => $line, 'odds' => $odds, 'market_estimate' => ['probability' => $probability, 'expected_return' => $return, 'bookmakers' => 3],
        ];
        $spread = $quote('spread', 'home', -7.5, 2.25, 0.44, 0.01);
        $homeMoneyline = $quote('moneyline', 'home', null, 1.36, 0.71, -0.0344);
        $homeMoneyline['estimate'] = ['conditional_win_probability' => 0.43, 'expected_return' => -0.41];
        $awayMoneyline = $quote('moneyline', 'away', null, 3.8, 0.29, 0.102);
        $awayMoneyline['estimate'] = ['conditional_win_probability' => 0.57, 'expected_return' => 1.16];
        $markets = [
            $homeMoneyline, $awayMoneyline,
            $quote('spread', 'home', -18.5, 5.5, 0.19, 0.045), $quote('spread', 'home', -17.5, 4.8, 0.22, 0.056),
            $spread, $quote('spread', 'home', -6.5, 1.9, 0.51, -0.031), $quote('spread', 'home', -8.5, 2.4, 0.42, 0.008),
            $quote('spread', 'away', 7.5, 1.7, 0.56, -0.048),
        ];
        $players = [
            $quote('Player Passing Touchdowns', 'Jared Goff - Over 1.5', null, 1.75, 0.58, 0.015),
            $quote('Player Passing Touchdowns', 'Jared Goff - Under 1.5', null, 2.25, 0.42, 0.02),
            $quote('Player Passing Touchdowns', 'Jared Goff - Over 2.5', null, 3, 0.35, 0.05),
            $quote('Player Passing Touchdowns', 'Other QB - Over 0.5', null, 1.9, 0.53, 0.007),
        ];
        $result = app(NflDataService::class)->publicDetail(['odds' => ['markets' => $markets, 'player' => $players]], [
            ['type' => 'individual', 'market' => 'spread', 'selection' => 'home', 'line' => -7.5, 'legs' => [$spread]],
        ]);
        $this->assertSame('home', $result['odds']['markets'][0]['selection']);
        $this->assertCount(1, collect($result['odds']['markets'])->where('market', 'moneyline'));
        $this->assertSame('market', $result['odds']['markets'][0]['ranking']['method']);
        $this->assertSame(0.71, $result['odds']['markets'][0]['ranking']['probability']);
        $spreads = collect($result['odds']['markets'])->where('market', 'spread')->values();
        $this->assertSame(-7.5, $spreads[0]['line']);
        $this->assertTrue($spreads[0]['recommended']);
        $this->assertSame(['home', 'home', 'home'], $spreads->pluck('selection')->all());
        $this->assertSame(['Jared Goff - Over 1.5', 'Other QB - Over 0.5'], array_column($result['odds']['player'], 'selection'));
    }

    public function test_player_market_sections_are_normalized_and_unwanted_markets_are_removed(): void
    {
        $wanted = [
            'Player Touchdowns' => 'Touchdowns por jugadores',
            'Player Rushing Yards' => 'Yardas terrestres',
            'Player Rushing + Receiving Yards' => 'Yardas terrestres + yardas de recepción',
            'Player Carries' => 'Acarreos',
            'Player Receptions' => 'Recepciones',
            'Player Receiving Yards' => 'Yardas de recepción',
        ];
        $unwanted = [
            'Player Points and Assists', 'Player Longest Reception', 'Player Longest Pass Completion',
            'Player Interceptions Milestones', 'Player Triples', 'Player Assists',
        ];
        $bets = collect([...array_keys($wanted), ...$unwanted])->map(fn (string $name, int $index): array => [
            'name' => $name,
            'values' => [['value' => 'Jugador '.$index.' - Over 0.5', 'odd' => 1.9]],
        ])->all();
        $data = app(NflDataService::class)->odds([[
            'update' => now()->toIso8601String(), 'bookmakers' => [['id' => 1, 'name' => 'Casa', 'bets' => $bets]],
        ]]);
        $markets = array_column($data['player'], 'market');

        foreach ($wanted as $expected) {
            $this->assertContains($expected, $markets);
        }
        foreach ($unwanted as $excluded) {
            $this->assertNotContains($excluded, $markets);
        }

        $legacy = app(NflDataService::class)->publicDetail(['odds' => [
            'markets' => [],
            'player' => array_map(fn (string $market): array => [
                'id' => hash('sha256', $market), 'market' => $market, 'selection' => 'Jugador - Over 0.5', 'odds' => 1.9,
            ], $unwanted),
        ]]);
        $this->assertSame([], $legacy['odds']['player']);
    }

    public function test_live_score_uses_newer_scoring_events_instead_of_lagging_calendar(): void
    {
        $game = NflGame::factory()->create([
            'status' => 'Q2', 'kickoff_at' => now()->subHour(), 'calendar_updated_at' => now()->subMinutes(20),
            'scores' => ['home' => ['total' => 7], 'away' => ['total' => 0]],
            'detail_requested_at' => now(), 'detail_updated_at' => now(), 'next_refresh_at' => now()->addMinutes(20),
            'detail' => ['schema_version' => 3, 'updates' => ['scoring' => now()->toIso8601String()], 'scoring' => [
                'home' => [['score' => ['home' => 7, 'away' => 0]], ['score' => ['home' => 14, 'away' => 0]]], 'away' => [],
            ]],
        ]);
        Http::fake(['v1.american-football.api-sports.io/*' => Http::response(['errors' => [], 'response' => []])]);

        $this->get(route('public.detalle', $game))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('game.scores.home.total', 14)->where('game.scores.away.total', 0)->has('detail.scoring.home', 2));
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('matches.0.scores.home.total', 14));

        $game->update(['status' => 'FT']);
        $this->assertSame(7, data_get($game->displayScores(), 'home.total'));
    }

    public function test_viewed_live_detail_refreshes_game_data_without_regenerating_analysis(): void
    {
        $game = NflGame::factory()->create([
            'external_id' => 100, 'status' => 'Q2', 'kickoff_at' => now()->subHour(),
            'calendar_updated_at' => now()->subMinutes(10), 'detail_requested_at' => now()->subHour(),
            'detail_updated_at' => now()->subMinutes(10), 'next_refresh_at' => now()->addMinutes(20),
            'detail_status' => 'ready',
            'detail' => [
                'schema_version' => 3, 'game_stats' => [], 'scoring' => ['home' => [], 'away' => []],
                'injuries' => ['home' => [['name' => 'Jugador lesionado', 'status' => 'Out']]],
                'odds' => ['ranking_version' => 2, 'markets' => [], 'player' => []],
            ],
        ]);
        $homeId = $game->homeTeam->external_id;
        $awayId = $game->awayTeam->external_id;
        $calendar = $this->gamePayload($game->external_id);
        $calendar['game']['date']['timestamp'] = $game->kickoff_at->timestamp;
        $calendar['game']['status'] = ['short' => 'Q2', 'long' => 'Second Quarter'];
        $calendar['teams']['home']['id'] = $homeId;
        $calendar['teams']['away']['id'] = $awayId;
        $calendar['scores'] = ['home' => ['total' => 14], 'away' => ['total' => 7]];

        $analysis = GameAnalysis::factory()->for($game)->create(['content' => [
            'headline' => 'Análisis que debe conservarse', 'summary' => 'Contenido estable.',
            'factors' => [], 'risks' => [], 'context' => [],
        ]]);
        $pick = GamePick::factory()->for($analysis)->create(['reasoning' => 'Pick que debe conservarse.']);

        Http::fake(function (Request $request) use ($calendar, $homeId, $awayId) {
            if (str_contains($request->url(), 'games/statistics/teams')) {
                return Http::response(['errors' => [], 'response' => [
                    ['team' => ['id' => $homeId], 'statistics' => ['yards' => ['total' => 350]]],
                    ['team' => ['id' => $awayId], 'statistics' => ['yards' => ['total' => 280]]],
                ]]);
            }
            if (str_contains($request->url(), 'games/events')) {
                return Http::response(['errors' => [], 'response' => [[
                    'team' => ['id' => $homeId], 'player' => ['name' => 'Anotador nuevo'],
                    'type' => 'TD', 'score' => ['home' => 14, 'away' => 7],
                ]]]);
            }
            if (str_contains($request->url(), 'date=')) {
                return Http::response(['errors' => [], 'response' => [$calendar]]);
            }

            return Http::response(['errors' => [], 'response' => []]);
        });

        $this->get(route('public.detalle', $game))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('game.scores.home.total', 14)
                ->where('detail.game_stats.0.label', 'Yardas totales')
                ->where('detail.scoring.home.0.player', 'Anotador nuevo')
                ->where('analysis.content.headline', 'Análisis que debe conservarse'));

        $stored = $game->refresh();
        $this->assertEquals(350, data_get($stored->detail, 'game_stats.0.home'));
        $this->assertSame('Jugador lesionado', data_get($stored->detail, 'injuries.home.0.name'));
        $this->assertSame('Pick que debe conservarse.', $pick->refresh()->reasoning);
        $this->assertDatabaseCount('game_analyses', 1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'googleapis.com') || str_contains($request->url(), 'tavily.com'));

        $calls = count(Http::recorded());
        $this->get(route('public.detalle', $game))->assertOk();
        Http::assertSentCount($calls);
    }

    public function test_manual_refresh_bypasses_api_cache_updates_saved_data_and_preserves_analysis(): void
    {
        $game = NflGame::factory()->create([
            'external_id' => 100, 'status' => 'Q2', 'kickoff_at' => now()->subHour(),
            'detail_requested_at' => now()->subMinutes(6), 'detail_updated_at' => now()->subMinutes(6), 'next_refresh_at' => now()->addMinutes(20),
            'detail_status' => 'ready',
            'detail' => [
                'schema_version' => 3,
                'game_stats' => [['label' => 'Yardas totales', 'home' => 100, 'away' => 80]],
                'scoring' => ['home' => [], 'away' => []],
                'odds' => ['ranking_version' => 2, 'markets' => [], 'player' => []],
                'recent' => ['home' => [], 'away' => []], 'h2h' => [],
            ],
        ]);
        $homeId = $game->homeTeam->external_id;
        $awayId = $game->awayTeam->external_id;
        $analysis = GameAnalysis::factory()->for($game)->create(['content' => [
            'headline' => 'Análisis conservado', 'summary' => 'Se mantiene igual.',
            'factors' => [], 'risks' => [], 'context' => [],
        ]]);
        $pick = GamePick::factory()->for($analysis)->create(['reasoning' => 'Pick conservado.']);
        $calendarCalls = 0;
        $statsCalls = 0;
        $calendar = $this->gamePayload($game->external_id);
        $calendar['game']['date']['timestamp'] = $game->kickoff_at->timestamp;
        $calendar['game']['status'] = ['short' => 'Q2', 'long' => 'Second Quarter'];
        $calendar['teams']['home']['id'] = $homeId;
        $calendar['teams']['away']['id'] = $awayId;

        Http::fake(function (Request $request) use (&$calendarCalls, &$statsCalls, $calendar, $homeId, $awayId) {
            if (str_contains($request->url(), 'games/statistics/teams')) {
                $statsCalls++;
                $yards = $statsCalls === 1 ? 100 : 350;

                return Http::response(['errors' => [], 'response' => [
                    ['team' => ['id' => $homeId], 'statistics' => ['yards' => ['total' => $yards]]],
                    ['team' => ['id' => $awayId], 'statistics' => ['yards' => ['total' => 280]]],
                ]]);
            }
            if (str_contains($request->url(), 'games/events')) {
                return Http::response(['errors' => [], 'response' => [[
                    'team' => ['id' => $homeId], 'player' => ['name' => 'Anotador manual'],
                    'type' => 'TD', 'score' => ['home' => 14, 'away' => 7],
                ]]]);
            }
            if (str_contains($request->url(), 'date=')) {
                $calendarCalls++;
                $updated = $calendar;
                $updated['scores'] = ['home' => ['total' => $calendarCalls === 1 ? 7 : 14], 'away' => ['total' => 7]];

                return Http::response(['errors' => [], 'response' => [$updated]]);
            }

            return Http::response(['errors' => [], 'response' => []]);
        });

        $provider = app(ProviderClient::class);
        $provider->sports('games', [
            'league' => config('pixelstats.sports.league'), 'date' => $game->kickoff_at->utc()->toDateString(),
        ], 360);
        $provider->sports('games/statistics/teams', ['id' => $game->external_id], 30);
        $this->assertSame(1, $calendarCalls);
        $this->assertSame(1, $statsCalls);
        $this->travelTo(now()->addSecond());

        $this->post(route('public.detalle.force-refresh', $game))
            ->assertRedirect(route('public.detalle', $game));

        $stored = $game->refresh();
        $this->assertSame(14, data_get($stored->scores, 'home.total'));
        $this->assertEquals(350, data_get($stored->detail, 'game_stats.0.home'));
        $this->assertSame('Anotador manual', data_get($stored->detail, 'scoring.home.0.player'));
        $this->assertSame('Análisis conservado', data_get($analysis->refresh()->content, 'headline'));
        $this->assertSame('Pick conservado.', $pick->refresh()->reasoning);
        $this->assertDatabaseCount('game_analyses', 1);
        $this->assertSame(2, $calendarCalls);
        $this->assertSame(2, $statsCalls);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'googleapis.com') || str_contains($request->url(), 'tavily.com'));
    }

    public function test_fresh_score_change_refreshes_scoring_once_even_before_detail_interval_expires(): void
    {
        $game = NflGame::factory()->create([
            'status' => 'Q2', 'kickoff_at' => now()->subHour(), 'calendar_updated_at' => now(),
            'scores' => ['home' => ['total' => 14], 'away' => ['total' => 0]],
            'detail_requested_at' => now()->subMinutes(20), 'detail_updated_at' => now()->subMinutes(20), 'next_refresh_at' => now()->addMinutes(10),
            'detail' => ['schema_version' => 3, 'updates' => ['scoring' => now()->subMinutes(20)->toIso8601String()], 'scoring' => [
                'home' => [['score' => ['home' => 7, 'away' => 0]]], 'away' => [],
            ]],
        ]);
        GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $teamId = $game->homeTeam->external_id;
        Http::fake(function (Request $request) use ($teamId) {
            if (str_contains($request->url(), 'games/events')) {
                return Http::response(['errors' => [], 'response' => [
                    ['team' => ['id' => $teamId], 'type' => 'TD', 'score' => ['home' => 7, 'away' => 0]],
                    ['team' => ['id' => $teamId], 'type' => 'TD', 'score' => ['home' => 14, 'away' => 0]],
                ]]);
            }

            return Http::response(['errors' => [], 'response' => []]);
        });

        $this->get(route('public.detalle', $game))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('game.scores.home.total', 14)->has('detail.scoring.home', 2));
        $this->get(route('public.detalle', $game))->assertOk();
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'games/events')));
        $this->assertFalse($game->refresh()->requiresScoringSync());
    }

    public function test_quota_and_provider_errors_preserve_saved_calendar(): void
    {
        NflGame::factory()->create();
        config(['pixelstats.sports.daily_limit' => 1]);
        Http::fake(['v1.american-football.api-sports.io/*' => Http::response(['errors' => ['plan' => 'Restricted'], 'response' => []])]);
        $data = app(NflDataService::class);

        $first = $data->syncDate(now()->toDateString());
        $this->assertStringContainsString('restringida', $first['error']);
        $second = app(ProviderClient::class)->sports('odds', ['game' => 1], 30);
        $this->assertStringContainsString('Cuota', $second['error']);
        $this->assertDatabaseCount('nfl_games', 1);
        Http::assertSentCount(1);
    }

    public function test_pushes_and_duplicate_versions_are_handled_in_history(): void
    {
        $game = NflGame::factory()->create(['kickoff_at' => now()->subHours(4), 'status' => 'FT', 'scores' => ['home' => ['total' => 21], 'away' => ['total' => 21]]]);
        foreach ([2, 1] as $offset) {
            $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHours($offset)]);
            GamePick::factory()->for($analysis)->create(['market' => 'total', 'selection' => 'over', 'line' => 42, 'fingerprint' => 'same']);
        }

        $settlements = app(PickSettlementService::class);
        $settlements->settle($game);
        $this->assertSame(2, GamePick::where('result', 'push')->count());
        $this->assertSame(1, $settlements->summary()['all']['push']);
        $this->assertEquals(0, $settlements->summary()['all']['profit']);
    }

    public function test_summary_counts_retrospective_results_and_parlays_without_duplicate_versions(): void
    {
        $game = NflGame::factory()->create(['kickoff_at' => now()->subDay(), 'status' => 'FT']);
        $pregame = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $retro = GameAnalysis::factory()->for($game)->create(['generated_at' => now(), 'content' => ['mode' => 'retrospective']]);
        GamePick::factory()->for($pregame)->create(['fingerprint' => 'winner', 'result' => 'won', 'odds' => 2]);
        GamePick::factory()->for($retro)->create(['fingerprint' => 'winner', 'result' => 'won', 'odds' => 2]);
        GamePick::factory()->for($retro)->create(['fingerprint' => 'loser', 'selection' => 'away', 'result' => 'lost', 'odds' => 2]);
        GamePick::factory()->for($retro)->create(['fingerprint' => 'push', 'market' => 'total', 'result' => 'push', 'odds' => 2]);
        GamePick::factory()->for($retro)->create(['fingerprint' => 'void', 'market' => 'spread', 'result' => 'void', 'odds' => 2]);
        GamePick::factory()->for($retro)->create(['fingerprint' => 'parlay', 'market' => 'parlay', 'type' => 'parlay', 'result' => 'won', 'odds' => null]);
        GamePick::factory()->for($retro)->create(['fingerprint' => 'pending', 'result' => 'retrospective']);
        $performance = app(PickSettlementService::class)->summary();
        $this->assertSame(6, $performance['all']['total']);
        $this->assertSame(1, $performance['all']['pregame']);
        $this->assertSame(5, $performance['all']['retrospective']);
        $this->assertSame(2, $performance['all']['won']);
        $this->assertSame(1, $performance['all']['lost']);
        $this->assertSame(1, $performance['all']['push']);
        $this->assertSame(1, $performance['all']['void']);
        $this->assertSame(1, $performance['all']['pending']);
        $this->assertEquals(66.7, $performance['all']['accuracy']);
        $this->assertEquals(0, $performance['all']['roi']);
        $this->assertSame(1, $performance['markets']['parlay']['won']);
        $this->assertSame(0, $performance['markets']['parlay']['quoted']);
        Http::fake(['v1.american-football.api-sports.io/*' => Http::response(['errors' => [], 'response' => []])]);
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('performance.all.total', 6)->where('performance.all.retrospective', 5)
            ->where('performance.all.push', 1)->where('performance.markets.parlay.won', 1));
    }

    public function test_probability_model_requires_five_results_per_team_and_accounts_for_push(): void
    {
        $game = NflGame::factory()->create();
        $recent = [];
        foreach (['home' => $game->homeTeam->external_id, 'away' => $game->awayTeam->external_id] as $side => $team) {
            foreach ([14, 21, 28, 24, 31] as $index => $points) {
                $recent[$side][] = [
                    'id' => $index, 'season' => $game->season, 'stage' => 'Regular Season', 'home_id' => $team,
                    'away_id' => 999999, 'home_score' => $points, 'away_score' => 17 + $index * 3,
                ];
            }
        }

        $estimates = app(MarketEstimateService::class);
        $this->assertNull($estimates->baseline($game, ['home' => $recent['home'], 'away' => array_slice($recent['away'], 0, 4)]));
        $baseline = $estimates->baseline($game, $recent);
        $this->assertNotNull($baseline);
        $over = $estimates->estimate(['market' => 'total', 'selection' => 'over', 'line' => 44, 'odds' => 1.9], $baseline);
        $under = $estimates->estimate(['market' => 'total', 'selection' => 'under', 'line' => 44, 'odds' => 1.9], $baseline);
        $this->assertGreaterThan(0, $over['push_probability']);
        $this->assertEqualsWithDelta(1, $over['win_probability'] + $under['win_probability'] + $over['push_probability'], 0.0001);
        $half = $estimates->estimate(['market' => 'total', 'selection' => 'over', 'line' => 44.5, 'odds' => 1.9], $baseline);
        $this->assertEquals(0, $half['push_probability']);
        $this->assertNull($estimates->estimate(['market' => 'total', 'selection' => 'over', 'line' => 44.5, 'odds' => 1.9], null));
    }

    private function gamePayload(int $id): array
    {
        return [
            'game' => ['id' => $id, 'stage' => 'Regular Season', 'week' => 'Week 16',
                'date' => ['timestamp' => now()->addHours(4)->timestamp],
                'status' => ['short' => 'NS', 'long' => 'Scheduled'], 'venue' => ['name' => 'Ford Field', 'city' => 'Detroit']],
            'league' => ['id' => 1, 'season' => now()->year],
            'teams' => ['home' => ['id' => 7, 'name' => 'Detroit Lions', 'logo' => null], 'away' => ['id' => 4, 'name' => 'New York Giants', 'logo' => null]],
            'scores' => ['home' => ['total' => null], 'away' => ['total' => null]],
        ];
    }

    private function oddsPayload(): array
    {
        return [
            'update' => now()->subHour()->toIso8601String(),
            'bookmakers' => [['name' => 'Fixture', 'bets' => [
                ['name' => 'Home/Away', 'values' => [['value' => 'Home', 'odd' => '1.85']]],
                ['name' => 'Asian Handicap', 'values' => [['value' => 'Home -3.5', 'odd' => '1.90']]],
                ['name' => 'Over/Under', 'values' => [['value' => 'Over 42.5', 'odd' => '1.91']]],
            ]]],
        ];
    }
}
