<?php

namespace Tests\Feature;

use App\Jobs\PrepareFootballFixture;
use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Services\FootballAnalysisService;
use App\Services\FootballGoalModel;
use App\Services\FootballSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FootballPlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        config([
            'pixelstats.football.key' => 'football-test', 'pixelstats.sports.key' => 'nfl-test',
            'pixelstats.gemini.key' => 'gemini-test', 'pixelstats.tavily.key' => 'tavily-test', 'pixelstats.queue_connection' => 'sync',
        ]);
        Http::preventStrayRequests();
    }

    public function test_free_calendar_imports_only_premier_league_and_keeps_nfl_isolated(): void
    {
        NflGame::factory()->create(['external_id' => 500]);
        $today = $this->payload(500);
        $tomorrow = $this->payload(501, now()->addDay()->timestamp);
        $otherLeague = $this->payload(502);
        $otherLeague['league']['id'] = 2;
        Http::fake(['v3.football.api-sports.io/fixtures*' => Http::response(['errors' => [], 'response' => [$today, $tomorrow, $otherLeague]])]);

        $this->get(route('football.index'), ['X-PixelStats-Timezone' => 'UTC'])->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('public/futbol/page')
                ->url('/futbol')->has('matches', 1)->where('matches.0.external_id', 500)
                ->has('upcoming', 1)->where('upcoming.0.external_id', 501)->has('previousMatches', 0));
        $this->get(route('football.index'))->assertOk();
        $this->assertDatabaseCount('football_fixtures', 2);
        $this->assertDatabaseCount('football_teams', 2);
        $this->assertDatabaseCount('nfl_games', 1);
        Http::assertSentCount(3);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'season=') || str_contains($request->url(), 'league=') || ! $request->hasHeader('x-apisports-key', 'football-test'));
    }

    public function test_sync_queues_unvisited_upcoming_fixtures_for_pregame_analysis(): void
    {
        Queue::fake();
        Http::fake(['v3.football.api-sports.io/fixtures*' => Http::response(['errors' => [], 'response' => []])]);
        $fixture = FootballFixture::factory()->create(['kickoff_at' => now()->addHours(6), 'status' => 'NS']);

        $this->artisan('pixelstats:sync-football')->assertSuccessful();

        Queue::assertPushed(PrepareFootballFixture::class, fn (PrepareFootballFixture $job): bool => $job->fixtureId === $fixture->id);
        $this->assertNotNull($fixture->refresh()->detail_requested_at);
    }

    public function test_pregame_detail_saves_only_valid_football_picks_and_reuses_the_analysis(): void
    {
        $fixture = FootballFixture::factory()->create(['external_id' => 500, 'calendar_updated_at' => now()->subMinute()]);
        $history = [];
        foreach (range(1, 120) as $id) {
            $history[] = [
                'external_id' => $id + 10000, 'season' => now()->year - 1,
                'home_team_external_id' => $fixture->homeTeam->external_id,
                'away_team_external_id' => $fixture->awayTeam->external_id,
                'kickoff_at' => now()->subDays($id + 2), 'home_goals' => 2, 'away_goals' => 1, 'imported_at' => now(),
            ];
        }
        DB::table('football_goal_results')->insert($history);
        $row = $this->payload(500, $fixture->kickoff_at->timestamp, $fixture);
        $draw = hash('sha256', 'result_1x2|draw|');
        $both = hash('sha256', 'both_score|yes|');
        $analysis = [
            'headline' => 'Análisis Premier League', 'summary' => 'Contexto previo.', 'factors' => ['Forma'], 'risks' => ['Incertidumbre'],
            'picks' => [
                ['candidate_id' => $draw, 'reasoning' => 'Resultado posible.', 'risk' => 'Riesgo.', 'source_refs' => ['sports']],
                ['candidate_id' => $both, 'reasoning' => 'Ambos marcan.', 'risk' => 'Riesgo.', 'source_refs' => ['sports']],
                ['candidate_id' => 'invalid', 'reasoning' => 'Inválido.', 'risk' => 'Riesgo.', 'source_refs' => ['sports']],
            ],
            'parlay' => ['candidate_ids' => [$draw, $both], 'reasoning' => 'Selecciones compatibles.', 'risk' => 'Riesgo.', 'source_refs' => ['sports']],
        ];
        Http::fake(function (Request $request) use ($row, $analysis) {
            $url = $request->url();
            if (str_contains($url, 'googleapis.com')) {
                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($analysis)]]]]]]);
            }
            if (str_contains($url, 'tavily.com')) {
                return Http::response(['results' => []]);
            }
            $data = match (true) {
                str_contains($url, '/fixtures?id=') => [$row],
                str_contains($url, '/odds?') => [[
                    'fixture' => ['id' => 500], 'update' => now()->subMinute()->toIso8601String(),
                    'bookmakers' => [['name' => 'Casa', 'bets' => [
                        ['name' => 'Match Winner', 'values' => [['value' => 'Home', 'odd' => '2'], ['value' => 'Draw', 'odd' => '3.2'], ['value' => 'Away', 'odd' => '4']]],
                        ['name' => 'Both Teams Score', 'values' => [['value' => 'Yes', 'odd' => '1.8'], ['value' => 'No', 'odd' => '2.1']]],
                    ]]],
                ]],
                str_contains($url, '/injuries?') => [],
                default => throw new \RuntimeException('Unexpected endpoint '.$url),
            };

            return Http::response(['errors' => [], 'response' => $data]);
        });

        $this->get(route('football.show', $fixture))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('public/futbol/detalle')->has('game.moneyline', 3)->has('analysis.picks', 3)
            ->where('analysis.marketDataAvailable', true)
            ->where('analysis.goalModel.version', FootballGoalModel::VERSION)
            ->where('analysis.goalModel.sample_league', 120)
            ->where('analysis.picks.0.legs.0.estimate.version', FootballGoalModel::VERSION)
            ->where('analysis.picks.0.selection', 'draw')->where('analysis.picks.0.odds', 3.2)
            ->where('analysis.picks.2.type', 'parlay')->where('analysis.picks.2.approximate_odds', null));
        $stored = $fixture->latestAnalysis()->firstOrFail();
        $this->assertSame(FootballGoalModel::VERSION, $stored->input_snapshot['goal_model']['version']);
        $this->assertEqualsWithDelta(
            $stored->input_snapshot['goal_model']['probabilities']['result_1x2']['draw'],
            $stored->picks()->firstOrFail()->legs[0]['estimate']['conditional_win_probability'],
            1e-10,
        );
        $requests = count(Http::recorded());
        $this->get(route('football.show', $fixture))->assertOk();
        Http::assertSentCount($requests);
        $this->assertDatabaseCount('football_analyses', 1);
        $this->assertDatabaseCount('football_picks', 3);
        $this->assertDatabaseCount('game_analyses', 0);
        $this->assertDatabaseCount('game_picks', 0);
    }

    public function test_backfilled_finished_fixture_is_marked_retrospective_and_included_in_accuracy(): void
    {
        $fixture = FootballFixture::factory()->create([
            'kickoff_at' => now()->subHours(3), 'status' => 'FT', 'finalized_at' => now(),
            'scores' => ['home' => ['total' => 1], 'away' => ['total' => 0]],
            'detail' => ['odds' => ['markets' => [[
                'id' => hash('sha256', 'result_1x2|draw|'), 'market' => 'result_1x2', 'selection' => 'draw', 'line' => null,
                'odds' => 3.2, 'bookmaker' => 'Casa', 'observed_at' => now()->subHours(4)->toIso8601String(),
            ]]], 'recent' => ['home' => [], 'away' => []], 'h2h' => []],
        ]);
        $response = [
            'headline' => 'Reconstrucción retrospectiva', 'summary' => 'Con cuotas observadas antes del inicio.',
            'factors' => [], 'risks' => ['No es un pronóstico prepartido.'],
            'picks' => [[
                'candidate_id' => hash('sha256', 'result_1x2|draw|'), 'reasoning' => 'Cuota histórica.',
                'risk' => 'Sin evaluación prepartido.', 'source_refs' => ['sports'],
            ]],
            'parlay' => null,
        ];
        Http::fake(function (Request $request) use ($response) {
            if (str_contains($request->url(), 'tavily.com')) {
                return Http::response(['results' => []]);
            }
            if (str_contains($request->url(), 'googleapis.com')) {
                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($response)]]]]]]);
            }

            throw new \RuntimeException('Unexpected analysis request '.$request->url());
        });

        app(FootballAnalysisService::class)->generate($fixture, $fixture->detail, retrospective: true);

        $analysis = $fixture->latestAnalysis()->with('picks')->firstOrFail();
        $this->assertSame('retrospective', $analysis->content['mode']);
        $this->assertSame('retrospective', $analysis->picks->sole()->result);

        app(FootballSettlementService::class)->settle($fixture, includeRetrospective: true);

        $this->assertSame('lost', $analysis->picks->sole()->refresh()->result);
        $summary = app(FootballSettlementService::class)->summary()['all'];
        $this->assertSame(1, $summary['total']);
        $this->assertSame(1, $summary['lost']);
        $this->assertSame(1, $summary['retrospective']);
        $this->assertEquals(0, $summary['accuracy']);
    }

    public function test_fixture_without_saved_quotes_stores_analysis_and_explains_why_picks_are_absent(): void
    {
        $fixture = FootballFixture::factory()->create();
        $response = [
            'headline' => 'Contexto del partido', 'summary' => 'Hay contexto deportivo, pero faltan cuotas guardadas.',
            'factors' => ['Forma reciente'], 'risks' => ['Cuotas no disponibles.'], 'picks' => [], 'parlay' => null,
        ];
        Http::fake(function (Request $request) use ($response) {
            if (str_contains($request->url(), 'tavily.com')) {
                return Http::response(['results' => []]);
            }
            if (str_contains($request->url(), 'googleapis.com')) {
                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($response)]]]]]]);
            }

            throw new \RuntimeException('Unexpected analysis request '.$request->url());
        });

        app(FootballAnalysisService::class)->generate($fixture, ['recent' => [], 'h2h' => []]);

        $analysis = $fixture->latestAnalysis()->with('picks')->firstOrFail();
        $this->assertSame('pregame', $analysis->content['mode']);
        $this->assertCount(0, $analysis->picks);
        $this->assertStringContainsString('No hay cuotas prepartido guardadas', $analysis->content['risks'][1]);

        $fixture->update(['detail_status' => 'ready', 'detail_requested_at' => now(), 'next_refresh_at' => now()->addHour()]);
        $this->get(route('football.show', $fixture))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('analysis.marketDataAvailable', false));

        app(FootballAnalysisService::class)->generate($fixture, ['recent' => [], 'h2h' => []]);
        $this->assertDatabaseCount('football_analyses', 1);
    }

    public function test_backfill_recovers_recent_historical_odds_and_settles_retrospective_picks(): void
    {
        $kickoff = now()->subHours(3);
        $fixture = FootballFixture::factory()->create([
            'kickoff_at' => $kickoff, 'status' => 'FT', 'finalized_at' => now(),
            'scores' => ['home' => ['total' => 2], 'away' => ['total' => 0]],
            'detail' => ['recent' => ['home' => [], 'away' => []], 'h2h' => []],
            'final_snapshot' => ['fixture' => [], 'detail' => ['recent' => ['home' => [], 'away' => []], 'h2h' => []]],
        ]);
        $fixture->analyses()->create([
            'model' => 'test', 'input_snapshot' => [], 'sources' => [], 'generated_at' => now(),
            'content' => ['mode' => 'retrospective', 'headline' => 'Análisis previo', 'summary' => 'Sin cuotas guardadas.', 'factors' => [], 'risks' => []],
        ]);
        $home = hash('sha256', 'result_1x2|home|');
        $bothNo = hash('sha256', 'both_score|no|');
        $analysis = [
            'headline' => 'Reconstrucción con cuotas históricas', 'summary' => 'Se conservaron mercados anteriores al inicio.',
            'factors' => ['Ventaja local.'], 'risks' => ['Es un análisis retrospectivo.'],
            'picks' => [
                ['candidate_id' => $home, 'reasoning' => 'Cuota previa disponible.', 'risk' => 'Riesgo de resultado.', 'source_refs' => ['sports']],
                ['candidate_id' => $bothNo, 'reasoning' => 'Las dos cuotas muestran el mercado.', 'risk' => 'Puede haber gol visitante.', 'source_refs' => ['sports']],
            ],
            'parlay' => [
                'candidate_ids' => [$home, $bothNo], 'reasoning' => 'Mercados compatibles.',
                'risk' => 'El parlay acumula riesgo.', 'source_refs' => ['sports'],
            ],
        ];
        $odds = [[
            'fixture' => ['id' => $fixture->external_id], 'update' => $kickoff->subMinute()->toIso8601String(),
            'bookmakers' => [['name' => 'Casa', 'bets' => [
                ['name' => 'Match Winner', 'values' => [['value' => 'Home', 'odd' => '1.8'], ['value' => 'Draw', 'odd' => '3.2'], ['value' => 'Away', 'odd' => '4.0']]],
                ['name' => 'Both Teams Score', 'values' => [['value' => 'Yes', 'odd' => '1.9'], ['value' => 'No', 'odd' => '1.8']]],
            ]]],
        ]];
        Http::fake(function (Request $request) use ($analysis, $fixture, $odds) {
            $url = $request->url();
            if (str_contains($url, 'googleapis.com')) {
                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($analysis)]]]]]]);
            }
            if (str_contains($url, 'tavily.com')) {
                return Http::response(['results' => []]);
            }
            if (str_contains($url, 'v3.football.api-sports.io/odds')) {
                return Http::response(['errors' => [], 'response' => $odds]);
            }

            throw new \RuntimeException('Unexpected backfill request '.$url.' for fixture '.$fixture->id);
        });

        $this->artisan('pixelstats:backfill-analyses --sport=football --days=3')
            ->expectsOutputToContain('Fútbol: 1 partidos pendientes.')
            ->expectsOutputToContain('1 análisis nuevos, 1 retrospectivos, 3 picks liquidados')
            ->assertSuccessful();

        $latest = $fixture->latestAnalysis()->with('picks')->firstOrFail();
        $this->assertSame('retrospective', $latest->content['mode']);
        $this->assertCount(5, data_get($latest->input_snapshot, 'available_markets'));
        $this->assertCount(3, $latest->picks);
        $this->assertSame(['won', 'won', 'won'], $latest->picks->pluck('result')->all());
        $this->assertCount(5, data_get($fixture->refresh()->final_snapshot, 'detail.odds.markets'));
        $summary = app(FootballSettlementService::class)->summary()['all'];
        $this->assertSame(3, $summary['total']);
        $this->assertSame(3, $summary['won']);
        $this->assertSame(3, $summary['retrospective']);
    }

    public function test_incomplete_final_data_is_retried_and_real_draw_picks_are_settled_once(): void
    {
        $fixture = FootballFixture::factory()->create([
            'external_id' => 500, 'kickoff_at' => now()->subHours(5), 'status' => 'FT',
            'calendar_updated_at' => now()->subHour(),
        ]);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $fixture->kickoff_at->subHour()]);
        $draw = FootballPick::factory()->for($analysis)->create(['selection' => 'draw']);
        $personal = PersonalBet::factory()->create(['football_pick_id' => $draw->id, 'sport' => 'football', 'stake_cents' => 10000, 'odds' => '3.20']);
        $home = FootballPick::factory()->for($analysis)->create(['selection' => 'home']);
        $both = FootballPick::factory()->for($analysis)->create(['market' => 'both_score', 'selection' => 'yes']);
        $parlay = FootballPick::factory()->for($analysis)->create(['type' => 'parlay', 'market' => 'parlay', 'legs' => [
            ['market' => 'result_1x2', 'selection' => 'draw'], ['market' => 'both_score', 'selection' => 'yes'],
        ]]);
        $row = $this->payload(500, $fixture->kickoff_at->timestamp, $fixture);
        $row['fixture']['status'] = ['short' => 'FT', 'long' => 'Match Finished'];
        $row['goals'] = $row['score']['fulltime'] = ['home' => 1, 'away' => 1];
        $row['events'] = [
            ['type' => 'Goal', 'team' => $row['teams']['home'], 'time' => ['elapsed' => 30], 'player' => ['name' => 'Jugador A']],
            ['type' => 'Goal', 'team' => $row['teams']['away'], 'time' => ['elapsed' => 80], 'player' => ['name' => 'Jugador B']],
        ];
        $row['lineups'] = [['team' => $row['teams']['home']], ['team' => $row['teams']['away']]];
        $complete = false;
        Http::fake(function (Request $request) use ($row, &$complete) {
            if (str_contains($request->url(), '/fixtures?date=')) {
                return Http::response(['errors' => [], 'response' => []]);
            }
            if (str_contains($request->url(), '/fixtures?id=')) {
                $row['statistics'] = $complete ? [
                    ['team' => $row['teams']['home'], 'statistics' => [['type' => 'Total Shots', 'value' => 8]]],
                    ['team' => $row['teams']['away'], 'statistics' => [['type' => 'Total Shots', 'value' => 5]]],
                ] : [];

                return Http::response(['errors' => [], 'response' => [$row]]);
            }
            throw new \RuntimeException('Unexpected endpoint '.$request->url());
        });

        PrepareFootballFixture::dispatchSync($fixture->id);
        $this->assertNull($fixture->refresh()->finalized_at);
        $this->assertSame('partial', $fixture->detail_status);
        $this->assertSame('pending', $draw->refresh()->result);
        $this->assertSame('pending', $personal->refresh()->status);
        $complete = true;
        $this->travel(31)->minutes();
        $this->artisan('pixelstats:sync-football')->assertSuccessful();
        $this->assertNotNull($fixture->refresh()->finalized_at);
        $this->assertSame('won', $draw->refresh()->result);
        $this->assertSame('won', $personal->refresh()->status);
        $this->assertSame(32000, $personal->return_cents);
        $this->assertSame('lost', $home->refresh()->result);
        $this->assertSame('won', $both->refresh()->result);
        $this->assertSame('won', $parlay->refresh()->result);
        $this->assertSame('pregame', $fixture->post_match_review['mode']);
        $this->assertSame(3, $fixture->post_match_review['counts']['won']);
        $this->assertSame(1, $fixture->post_match_review['counts']['lost']);

        $this->get(route('football.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('matches', 0)->has('previousMatches', 1)->where('previousMatches.0.id', $fixture->id));
        $requests = count(Http::recorded());
        $this->get(route('football.show', $fixture))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('game.archived', true)->where('detail.game_stats.0.home', 8)->where('analysis.picks.0.result', 'won'));
        PrepareFootballFixture::dispatchSync($fixture->id, true);
        Http::assertSentCount($requests);
    }

    public function test_summary_combines_pregame_and_retrospective_results_without_counting_duplicate_picks(): void
    {
        $fixture = FootballFixture::factory()->create(['kickoff_at' => now()->subDay(), 'status' => 'FT', 'finalized_at' => now()]);
        $pregame = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $fixture->kickoff_at->subHour()]);
        $retro = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => now(), 'content' => ['mode' => 'retrospective']]);
        FootballPick::factory()->for($pregame)->create(['fingerprint' => 'home', 'result' => 'won', 'odds' => 2]);
        FootballPick::factory()->for($retro)->create(['fingerprint' => 'home', 'result' => 'won', 'odds' => 2]);
        FootballPick::factory()->for($retro)->create(['fingerprint' => 'draw', 'selection' => 'draw', 'result' => 'lost', 'odds' => 3]);
        FootballPick::factory()->for($retro)->create(['fingerprint' => 'total', 'market' => 'goals_total', 'selection' => 'over', 'result' => 'push', 'odds' => 2]);
        FootballPick::factory()->for($retro)->create(['fingerprint' => 'parlay', 'market' => 'parlay', 'type' => 'parlay', 'result' => 'won', 'odds' => null]);
        FootballPick::factory()->for($retro)->create(['fingerprint' => 'pending', 'result' => 'retrospective']);

        Http::fake(['v3.football.api-sports.io/fixtures*' => Http::response(['errors' => [], 'response' => []])]);
        $this->get(route('football.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('performance.all.total', 5)->where('performance.all.pregame', 1)->where('performance.all.retrospective', 4)
            ->where('performance.all.won', 2)->where('performance.all.lost', 1)->where('performance.all.push', 1)
            ->where('performance.all.pending', 1)->where('performance.all.accuracy', 66.7)
            ->where('performance.all.roi', 0)->where('performance.markets.parlay.won', 1));
    }

    private function payload(int $id, ?int $timestamp = null, ?FootballFixture $fixture = null): array
    {
        return [
            'fixture' => ['id' => $id, 'timestamp' => $timestamp ?? now()->addHour()->timestamp, 'status' => ['short' => 'NS', 'long' => 'Not Started'], 'venue' => ['name' => 'Stadium', 'city' => 'London']],
            'league' => ['id' => 39, 'season' => now()->year, 'round' => 'Regular Season - 18'],
            'teams' => [
                'home' => ['id' => $fixture?->homeTeam->external_id ?? 10, 'name' => 'Local FC', 'logo' => null],
                'away' => ['id' => $fixture?->awayTeam->external_id ?? 20, 'name' => 'Visitante FC', 'logo' => null],
            ],
            'goals' => ['home' => null, 'away' => null], 'score' => ['fulltime' => ['home' => null, 'away' => null]],
            'events' => [], 'statistics' => [], 'lineups' => [],
        ];
    }
}
