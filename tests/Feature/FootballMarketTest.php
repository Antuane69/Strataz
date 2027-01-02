<?php

namespace Tests\Feature;

use App\Jobs\PrepareFootballFixture;
use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\FootballTeam;
use App\Models\PersonalBet;
use App\Services\FootballAnalysisService;
use App\Services\FootballDataService;
use App\Services\FootballMarketService;
use App\Services\FootballSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FootballMarketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        config(['pixelstats.football.key' => 'football-test', 'pixelstats.gemini.key' => 'gemini-test', 'pixelstats.tavily.key' => 'tavily-test', 'pixelstats.queue_connection' => 'sync']);
        Http::preventStrayRequests();
    }

    private function fixture(array $attributes = []): FootballFixture
    {
        $home = FootballTeam::factory()->create(['external_id' => 10]);
        $away = FootballTeam::factory()->create(['external_id' => 20]);

        return FootballFixture::factory()->for($home, 'homeTeam')->for($away, 'awayTeam')->create([
            'external_id' => 500, ...$attributes,
        ]);
    }

    private function row(FootballFixture $fixture): array
    {
        return [
            'league' => ['id' => 39, 'season' => $fixture->season],
            'fixture' => ['id' => $fixture->external_id, 'timestamp' => $fixture->kickoff_at->timestamp, 'status' => ['short' => 'FT']],
            'teams' => ['home' => ['id' => 10, 'name' => $fixture->homeTeam->name], 'away' => ['id' => 20, 'name' => $fixture->awayTeam->name]],
            'score' => ['fulltime' => ['home' => 2, 'away' => 1]],
            'goals' => ['home' => 2, 'away' => 1],
            'events' => [
                ['type' => 'Goal', 'team' => ['id' => 10], 'player' => ['id' => 101]],
                ['type' => 'Goal', 'team' => ['id' => 10], 'player' => ['id' => 103]],
                ['type' => 'Goal', 'team' => ['id' => 20], 'player' => ['id' => 201]],
            ],
            'lineups' => [
                ['team' => ['id' => 10], 'startXI' => [
                    ['player' => ['id' => 101, 'name' => 'A. García']],
                    ['player' => ['id' => 103, 'name' => 'David Robert Missing']],
                ]],
                ['team' => ['id' => 20], 'startXI' => [['player' => ['id' => 201, 'name' => 'B. Jones']]]],
            ],
            'statistics' => [
                ['team' => ['id' => 10], 'statistics' => [['type' => 'Corner Kicks', 'value' => 7], ['type' => 'Total Shots', 'value' => 12], ['type' => 'Shots on Goal', 'value' => 5]]],
                ['team' => ['id' => 20], 'statistics' => [['type' => 'Corner Kicks', 'value' => 3], ['type' => 'Total Shots', 'value' => 9], ['type' => 'Shots on Goal', 'value' => 3]]],
            ],
            'players' => [
                ['team' => ['id' => 10], 'players' => [
                    ['player' => ['id' => 101, 'name' => 'A. García'], 'statistics' => [['games' => ['minutes' => 90], 'shots' => ['total' => 4, 'on' => 2], 'goals' => ['total' => 1]]]],
                    ['player' => ['id' => 102, 'name' => 'C. Bench'], 'statistics' => [['games' => ['minutes' => 0], 'shots' => ['total' => 0, 'on' => 0], 'goals' => ['total' => 0]]]],
                    ['player' => ['id' => 103, 'name' => 'D. Missing'], 'statistics' => [['games' => ['minutes' => 15], 'shots' => ['total' => null, 'on' => null], 'goals' => ['total' => 1]]]],
                ]],
                ['team' => ['id' => 20], 'players' => [
                    ['player' => ['id' => 201, 'name' => 'B. Jones'], 'statistics' => [['games' => ['minutes' => 90], 'shots' => ['total' => 2, 'on' => 1], 'goals' => ['total' => 1]]]],
                ]],
            ],
        ];
    }

    private function odds(FootballFixture $fixture): array
    {
        $bets = [
            'Match Winner' => ['Home', 'Away'],
            'Corners Over Under' => ['Over 9.5', 'Under 10', 'Over 10.25'],
            'Home Corners Over/Under' => ['Over 5.5'],
            'Away Corners Over/Under' => ['Over 5.5'],
            'Corners 1x2' => ['Home', 'Draw', 'Away'],
            'Total Shots' => ['Over 20.5'],
            'Total ShotOnGoal' => ['Over 7.5'],
            'Away Player Shots Total' => ['Under 10.5'],
            'Home Player Shots' => ['Alex Garcia - 3', 'Chris Bench - 3', 'No Goalscorer'],
            'Home Player Shots On Target Total' => ['Alex Garcia - 2'],
            'Away Player Shots On Target Total' => ['Ben Jones', 'Ben Jones - 1'],
            'Anytime Goal Scorer' => ['Alex Garcia', 'No Goalscorer'],
            'Home Anytime Goal Scorer' => ['Alex Garcia'],
            'First Goal Scorer' => ['Alex Garcia'],
            'Corners (1st Half)' => ['Over 2.5'],
        ];

        return [[
            'fixture' => ['id' => $fixture->external_id],
            'update' => $fixture->kickoff_at->subHours(2)->toIso8601String(),
            'bookmakers' => [['name' => 'Casa', 'bets' => collect($bets)->map(fn (array $values, string $name): array => [
                'name' => $name, 'values' => array_map(fn (string $value): array => ['value' => $value, 'odd' => '2.00'], $values),
            ])->values()->all()]],
        ]];
    }

    public function test_parses_real_market_formats_distinguishes_subjects_and_excludes_ambiguous_lines(): void
    {
        $fixture = $this->fixture();
        $quotes = collect(app(FootballDataService::class)->odds($this->odds($fixture), $fixture, $this->row($fixture)['lineups']));
        $this->assertSame(2, $quotes->where('market', 'team_corners')->count());
        $this->assertSame(2, $quotes->where('market', 'player_shots')->count());
        $this->assertSame(2, $quotes->where('market', 'player_shots_on_target')->count());
        $scorer = $quotes->where('market', 'player_goals')->sole();
        $this->assertSame('Alex Garcia', $scorer['player_name']);
        $this->assertSame(101, $scorer['player_id']);
        $this->assertSame('home', $scorer['team_side']);
        $this->assertSame('at_least', $scorer['selection']);
        $this->assertEquals(1, $scorer['line']);
        $this->assertSame('away', $quotes->where('market', 'team_shots')->sole()['team_side']);
        $this->assertFalse($quotes->contains('line', 10.25));
        $this->assertSame($quotes->count(), $quotes->pluck('id')->unique()->count());
        $this->assertTrue($quotes->contains('id', hash('sha256', 'result_1x2|home|')));
    }

    public function test_liquidation_uses_official_team_and_player_statistics_and_keeps_missing_data_unresolved(): void
    {
        $fixture = $this->fixture(['kickoff_at' => now()->subHours(5), 'status' => 'FT', 'finalized_at' => now(), 'scores' => ['home' => ['total' => 2], 'away' => ['total' => 1]]]);
        $fixture->update(['final_snapshot' => ['fixture' => $this->row($fixture)]]);
        $markets = app(FootballMarketService::class);
        $settlements = app(FootballSettlementService::class);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $fixture->kickoff_at->subHour()]);
        $cases = [
            ['Corners Over Under', 'Over 9.5', 'won'],
            ['Corners Over Under', 'Under 10', 'push'],
            ['Home Corners Over/Under', 'Under 6.5', 'lost'],
            ['Corners 1x2', 'Home', 'won'],
            ['Total Shots', 'Over 20.5', 'won'],
            ['Total ShotOnGoal', 'Under 8.5', 'won'],
            ['Away Player Shots Total', 'Under 9.5', 'won'],
            ['Home Player Shots', 'Alex Garcia - 4', 'won'],
            ['Home Player Shots On Target Total', 'Alex Garcia - 3', 'lost'],
            ['Anytime Goal Scorer', 'Alex Garcia', 'won'],
            ['Home Player Shots', 'Chris Bench - 1', 'void'],
            ['Home Player Shots', 'David Missing - 1', 'unresolved'],
            ['Home Player Goals', 'David Robert Missing - 1', 'won'],
            ['Home Player Shots', 'Unknown Player - 1', 'unresolved'],
        ];

        foreach ($cases as $index => [$name, $value, $expected]) {
            $leg = $markets->parse($name, $value);
            $this->assertNotNull($leg);
            $pick = FootballPick::factory()->for($analysis)->create([
                'market' => $leg['market'], 'selection' => $leg['selection'], 'line' => $leg['line'],
                'legs' => [$leg], 'fingerprint' => 'case-'.$index,
            ]);
            $settlements->settle($fixture);
            $this->assertSame($expected, $pick->refresh()->result);
            $this->assertSame($expected === 'unresolved', $pick->settled_at === null);
        }

        $parlay = FootballPick::factory()->for($analysis)->create([
            'market' => 'parlay', 'type' => 'parlay', 'legs' => [
                $markets->parse('Home Player Shots', 'Alex Garcia - 2'), $markets->parse('Away Corners Over/Under', 'Under 4.5'),
            ],
        ]);
        $settlements->settle($fixture);
        $this->assertSame('won', $parlay->refresh()->result);
    }

    public function test_parlay_accepts_distinct_players_and_rejects_contradictory_or_redundant_legs(): void
    {
        $markets = app(FootballMarketService::class);
        $this->assertTrue($markets->compatible([
            $markets->parse('Home Player Shots', 'Alex Garcia - 2'),
            $markets->parse('Away Player Shots', 'Ben Jones - 2'),
            $markets->parse('Corners Over Under', 'Over 8.5'),
        ]));
        $this->assertFalse($markets->compatible([
            $markets->parse('Home Player Shots', 'Alex Garcia - 3'),
            $markets->parse('Home Player Shots', 'Alex Garcia - 1'),
        ]));
        $this->assertFalse($markets->compatible([
            $markets->parse('Home Corners Over/Under', 'Over 6.5'),
            $markets->parse('Corners Over Under', 'Under 5.5'),
        ]));
        $this->assertFalse($markets->compatible([
            $markets->parse('Home Player Shots On Target Total', 'Alex Garcia - 3'),
            $markets->parse('Home Player Shots', 'Alex Garcia Under 2.5'),
        ]));
        $this->assertFalse($markets->compatible([
            $markets->parse('Home Anytime Goal Scorer', 'Alex Garcia'),
            $markets->parse('Away Anytime Goal Scorer', 'Ben Jones'),
            $markets->parse('Both Teams Score', 'No'),
        ]));
        $this->assertFalse($markets->compatible([
            $markets->parse('Total Shots', 'Under 9.5'),
            $markets->parse('Home Team Shots On Target', 'Over 5.5'),
            $markets->parse('Away Team Shots On Target', 'Over 4.5'),
        ]));
    }

    public function test_ai_receives_new_markets_and_can_save_a_parlay_unrelated_to_individual_picks(): void
    {
        $fixture = $this->fixture();
        $prior = FootballFixture::factory()->for($fixture->homeTeam, 'homeTeam')->for($fixture->awayTeam, 'awayTeam')->create([
            'kickoff_at' => now()->subDays(3), 'status' => 'FT', 'finalized_at' => now()->subDays(2),
        ]);
        $prior->update(['final_snapshot' => ['fixture' => $this->row($prior)]]);
        $late = FootballFixture::factory()->for($fixture->homeTeam, 'homeTeam')->for($fixture->awayTeam, 'awayTeam')->create([
            'kickoff_at' => now()->subDays(2), 'status' => 'FT', 'finalized_at' => now()->addHour(),
        ]);
        $late->update(['final_snapshot' => ['fixture' => $this->row($late)]]);
        $quotes = app(FootballDataService::class)->odds($this->odds($fixture), $fixture, $this->row($fixture)['lineups']);
        $markets = app(FootballMarketService::class);
        $single = $markets->fingerprint($markets->parse('Match Winner', 'Home'));
        $corners = $markets->fingerprint($markets->parse('Corners Over Under', 'Over 9.5'));
        $shots = $markets->fingerprint($markets->parse('Home Player Shots', 'Alex Garcia - 3'));
        $previous = FootballAnalysis::factory()->for($fixture)->create([
            'generated_at' => now()->subMinutes(5), 'input_snapshot' => ['available_markets' => [['id' => $single, 'market' => 'result_1x2']]],
        ]);
        $previousPick = FootballPick::factory()->for($previous)->create(['fingerprint' => $single]);
        $response = [
            'headline' => 'Análisis', 'summary' => 'Evidencia de prueba.', 'factors' => [], 'risks' => [],
            'picks' => [['candidate_id' => $single, 'reasoning' => 'Resultado.', 'risk' => 'Riesgo.', 'source_refs' => ['sports']]],
            'parlay' => ['candidate_ids' => [$corners, $shots], 'reasoning' => 'Combinación independiente.', 'risk' => 'Cuota combinada por verificar.', 'source_refs' => ['sports']],
        ];
        Http::fake(function (Request $request) use ($response, $corners, $shots) {
            if (str_contains($request->url(), 'tavily.com')) {
                return Http::response(['results' => []]);
            }
            if (str_contains($request->url(), 'googleapis.com')) {
                $context = json_decode(data_get($request->data(), 'contents.0.parts.0.text'), true);
                $this->assertContains($corners, array_column($context['available_markets'], 'id'));
                $this->assertContains($shots, array_column($context['available_markets'], 'id'));
                $this->assertArrayHasKey('market_history', $context);
                $this->assertCount(1, $context['market_history']['home']);
                $this->assertSame(12, data_get($context, 'market_history.home.0.statistics.shots.for'));
                $this->assertSame(4, data_get($context, 'market_history.home.0.players.0.shots'));
                $this->assertStringContainsString('ninguno', data_get($request->data(), 'systemInstruction.parts.0.text'));

                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($response)]]]]]]);
            }

            throw new \RuntimeException('Unexpected endpoint '.$request->url());
        });

        app(FootballAnalysisService::class)->generate($fixture, ['odds' => ['markets' => $quotes]]);
        $picks = $fixture->latestAnalysis()->firstOrFail()->picks;
        $this->assertCount(2, $picks);
        $this->assertSame($single, $picks->firstWhere('type', 'individual')->fingerprint);
        $parlay = $picks->firstWhere('type', 'parlay');
        $this->assertSame([$corners, $shots], array_column($parlay->legs, 'id'));
        $this->assertNull($parlay->odds);
        $this->assertDatabaseCount('football_analyses', 2);
        $this->assertModelExists($previousPick);

        $requests = count(Http::recorded());
        app(FootballAnalysisService::class)->generate($fixture, ['odds' => ['markets' => $quotes]]);
        Http::assertSentCount($requests);
        $this->assertDatabaseCount('football_analyses', 2);
    }

    public function test_finalization_recovers_player_statistics_when_missing_from_fixture_response(): void
    {
        $fixture = $this->fixture(['kickoff_at' => now()->subHours(5), 'status' => 'FT', 'scores' => ['home' => ['total' => 2], 'away' => ['total' => 1]]]);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $fixture->kickoff_at->subHour()]);
        $leg = app(FootballMarketService::class)->parse('Home Player Shots', 'Alex Garcia - 3');
        $pick = FootballPick::factory()->for($analysis)->create(['market' => $leg['market'], 'selection' => $leg['selection'], 'line' => $leg['line'], 'legs' => [$leg]]);
        $row = $this->row($fixture);
        $players = $row['players'];
        unset($row['players']);
        Http::fake(function (Request $request) use ($row, $players) {
            $data = str_contains($request->url(), '/fixtures/players?') ? $players : [$row];

            return Http::response(['errors' => [], 'response' => $data]);
        });
        PrepareFootballFixture::dispatchSync($fixture->id);
        $this->assertNotNull($fixture->refresh()->finalized_at);
        $this->assertCount(2, data_get($fixture->final_snapshot, 'fixture.players'));
        $this->assertSame('won', $pick->refresh()->result);
        Http::assertSentCount(2);
    }

    public function test_custom_player_selection_recovers_specific_missing_field_before_archival(): void
    {
        $fixture = $this->fixture(['kickoff_at' => now()->subHours(5), 'status' => 'FT', 'scores' => ['home' => ['total' => 2], 'away' => ['total' => 1]]]);
        $reference = ['league' => 'football', 'match_id' => $fixture->id, 'match' => ['kickoff_at' => $fixture->kickoff_at->toIso8601String()]];
        $bet = PersonalBet::factory()->create(['type' => 'parlay', 'sport' => 'football', 'custom_parlay_snapshot' => ['legs' => [
            [...$reference, 'market' => 'player_shots', 'selection' => 'under', 'line' => 0.5, 'player_id' => 104, 'player_name' => 'Player Zero', 'team_side' => 'home'],
            [...$reference, 'market' => 'result_1x2', 'selection' => 'home'],
        ]]]);
        DB::table('personal_bet_parlay_matches')->insert(['personal_bet_id' => $bet->id, 'league' => 'football', 'match_id' => $fixture->id]);
        $row = $this->row($fixture);
        $row['players'][0]['players'][] = ['player' => ['id' => 104, 'name' => 'Player Zero'], 'statistics' => [['games' => ['minutes' => 15], 'shots' => ['total' => null]]]];
        $players = $row['players'];
        $players[0]['players'][3]['statistics'][0]['shots']['total'] = 0;
        Http::fake(fn (Request $request) => Http::response(['errors' => [], 'response' => str_contains($request->url(), '/fixtures/players?') ? $players : [$row]]));

        PrepareFootballFixture::dispatchSync($fixture->id);
        $this->assertNotNull($fixture->refresh()->finalized_at);
        $this->assertSame(0, data_get($fixture->final_snapshot, 'fixture.players.0.players.3.statistics.0.shots.total'));
        $this->assertSame('won', $bet->refresh()->status);
        Http::assertSentCount(2);
    }
}
