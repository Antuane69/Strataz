<?php

namespace Tests\Feature;

use App\Jobs\RecoverCustomParlayMarketData;
use App\Models\FootballFixture;
use App\Models\FootballTeam;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Services\NflPlayerMarketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomParlayMarketDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        config([
            'pixelstats.sports.key' => 'sports-test',
            'pixelstats.sports.daily_limit' => 100,
            'pixelstats.football.key' => 'football-test', 'pixelstats.football.daily_limit' => 100,
            'pixelstats.queue_connection' => 'sync',
        ]);
        Http::preventStrayRequests();
    }

    public function test_explicit_player_stat_zero_is_settled_and_missing_stat_stays_unresolved(): void
    {
        $markets = app(NflPlayerMarketService::class);
        $players = $markets->statistics([['team' => ['id' => 1], 'groups' => [
            ['name' => 'Rushing', 'players' => [
                ['player' => ['id' => 10, 'name' => 'Player Zero'], 'statistics' => [['name' => 'yards', 'value' => '0']]],
                ['player' => ['id' => 11, 'name' => 'Player Missing'], 'statistics' => []],
            ]],
        ]]]);
        $data = ['player_stats' => $players];
        $zero = ['market' => 'Yardas terrestres', 'selection' => 'under', 'line' => 0.5, 'player_id' => 10, 'player_name' => 'Player Zero'];
        $missing = ['market' => 'Yardas terrestres', 'selection' => 'under', 'line' => 0.5, 'player_id' => 11, 'player_name' => 'Player Missing'];

        $this->assertSame(0.0, $markets->observedValue($zero, $data));
        $this->assertSame('won', $markets->outcome($zero, $data));
        $this->assertNull($markets->observedValue($missing, $data));
        $this->assertSame('unresolved', $markets->outcome($missing, $data));
    }

    public function test_touchdowns_can_be_confirmed_from_archived_scoring_without_player_statistics(): void
    {
        $markets = app(NflPlayerMarketService::class);
        $leg = ['market' => NflPlayerMarketService::TOUCHDOWNS, 'selection' => 'at_least', 'line' => 1, 'player_id' => 7, 'player_name' => 'Player One'];
        $detail = ['scoring' => [
            'home' => [['type' => 'TD', 'player_id' => 7, 'player' => 'Player One']],
            'away' => [['type' => 'FG', 'player_id' => 8, 'player' => 'Kicker']],
        ]];

        $this->assertSame(1.0, $markets->observedValue($leg, $detail));
        $this->assertSame('won', $markets->outcome($leg, $detail));
        $this->assertSame('lost', $markets->outcome([...$leg, 'player_id' => 9, 'player_name' => 'Player Two'], $detail));
    }

    public function test_touchdowns_fall_back_to_exact_player_name_when_event_ids_are_missing(): void
    {
        $leg = ['market' => NflPlayerMarketService::TOUCHDOWNS, 'selection' => 'at_least', 'line' => 1, 'player_id' => 7, 'player_name' => 'Player One'];
        $detail = ['scoring' => [
            'home' => [['type' => 'TD', 'player' => 'Player One']],
            'away' => [['type' => 'FG', 'player' => 'Kicker']],
        ]];

        $this->assertSame('won', app(NflPlayerMarketService::class)->outcome($leg, $detail));
        $detail['scoring']['home'][] = ['type' => 'TD', 'player' => 'Player One', 'player_id' => 99];
        $this->assertSame(1.0, app(NflPlayerMarketService::class)->observedValue($leg, $detail));
    }

    public function test_archived_custom_parlay_recovers_missing_nfl_statistics_and_settles_from_confirmed_evidence(): void
    {
        $game = NflGame::factory()->create([
            'external_id' => 100, 'status' => 'FT', 'kickoff_at' => now()->subHours(9),
            'finalized_at' => now()->subHour(),
            'scores' => ['home' => ['total' => 27], 'away' => ['total' => 24]],
            'detail' => ['custom_market_evidence' => [
                'attempts' => 0, 'next_retry_at' => now()->subMinute()->toIso8601String(), 'observations' => [],
            ]],
            'final_snapshot' => [
                'game' => ['scores' => ['home' => ['total' => 27], 'away' => ['total' => 24]]],
                'detail' => ['scoring' => ['home' => [], 'away' => []]],
            ],
        ]);
        $bet = PersonalBet::factory()->create([
            'type' => 'parlay', 'stake_cents' => 10000, 'odds' => '2.50',
            'custom_parlay_snapshot' => ['legs' => [[
                'league' => 'nfl', 'match_id' => $game->id, 'market' => 'Yardas terrestres',
                'selection' => 'over', 'line' => 50.5, 'player_id' => 10, 'player_name' => 'Player One',
                'match' => ['kickoff_at' => $game->kickoff_at->toIso8601String()],
            ]]],
        ]);
        DB::table('personal_bet_parlay_matches')->insert([
            'personal_bet_id' => $bet->id, 'league' => 'nfl', 'match_id' => $game->id,
        ]);
        Http::fake([
            'v1.american-football.api-sports.io/games/statistics/players*' => Http::response(['errors' => [], 'response' => [
                ['team' => ['id' => $game->homeTeam->external_id], 'groups' => [['name' => 'Rushing', 'players' => [
                    ['player' => ['id' => 10, 'name' => 'Player One'], 'statistics' => [['name' => 'yards', 'value' => '70']]],
                ]]]],
                ['team' => ['id' => $game->awayTeam->external_id], 'groups' => [['name' => 'Rushing', 'players' => [
                    ['player' => ['id' => 11, 'name' => 'Player Two'], 'statistics' => [['name' => 'yards', 'value' => '20']]],
                ]]]],
            ]]),
        ]);

        RecoverCustomParlayMarketData::dispatchSync('nfl', $game->id);

        $bet->refresh();
        $this->assertSame('won', $bet->status);
        $this->assertSame(25000, $bet->return_cents);
        $this->assertSame('won', $bet->custom_parlay_results['legs'][0]['result']);
        $this->assertEquals(70.0, $bet->custom_parlay_results['legs'][0]['observed'] ?? null);
        $this->assertSame(1, $game->refresh()->detail['custom_market_evidence']['attempts']);
        Http::assertSentCount(1);
    }

    public function test_archived_custom_parlay_recovers_missing_premier_player_statistics_and_settles(): void
    {
        $home = FootballTeam::factory()->create(['external_id' => 10]);
        $away = FootballTeam::factory()->create(['external_id' => 20]);
        $fixture = FootballFixture::factory()->for($home, 'homeTeam')->for($away, 'awayTeam')->create([
            'external_id' => 500, 'status' => 'FT', 'kickoff_at' => now()->subHours(5), 'finalized_at' => now()->subHour(),
            'scores' => ['home' => ['total' => 2], 'away' => ['total' => 1]],
            'detail' => ['custom_market_evidence' => [
                'attempts' => 5, 'next_retry_at' => now()->subMinute()->toIso8601String(), 'observations' => [],
            ]],
            'final_snapshot' => ['fixture' => [
                'fixture' => ['status' => ['short' => 'FT']],
                'teams' => ['home' => ['id' => 10], 'away' => ['id' => 20]],
                'score' => ['fulltime' => ['home' => 2, 'away' => 1]],
            ]],
        ]);
        $bet = PersonalBet::factory()->create([
            'type' => 'parlay', 'sport' => 'football', 'stake_cents' => 10000, 'odds' => '1.80',
            'custom_parlay_snapshot' => ['legs' => [[
                'league' => 'football', 'match_id' => $fixture->id, 'market' => 'player_shots',
                'selection' => 'over', 'line' => 2.5, 'player_id' => 101, 'player_name' => 'Player One', 'team_side' => 'home',
                'match' => ['kickoff_at' => $fixture->kickoff_at->toIso8601String()],
            ]]],
        ]);
        DB::table('personal_bet_parlay_matches')->insert([
            'personal_bet_id' => $bet->id, 'league' => 'football', 'match_id' => $fixture->id,
        ]);
        Http::fake(['v3.football.api-sports.io/*' => Http::sequence()->push([], 429, ['x-ratelimit-requests-remaining' => '99'])->push(['errors' => [], 'response' => [
            ['team' => ['id' => 10], 'players' => [[
                'player' => ['id' => 101, 'name' => 'Player One'],
                'statistics' => [['games' => ['minutes' => 90], 'shots' => ['total' => 4]]],
            ]]],
            ['team' => ['id' => 20], 'players' => [[
                'player' => ['id' => 201, 'name' => 'Player Two'],
                'statistics' => [['games' => ['minutes' => 90], 'shots' => ['total' => 2]]],
            ]]],
        ]])]);

        RecoverCustomParlayMarketData::dispatchSync('football', $fixture->id);
        $this->assertSame('pending', $bet->refresh()->status);
        $this->assertSame(5, $fixture->refresh()->detail['custom_market_evidence']['attempts']);
        $this->travel(61)->seconds();

        RecoverCustomParlayMarketData::dispatchSync('football', $fixture->id);

        $bet->refresh();
        $this->assertSame('won', $bet->status);
        $this->assertSame(18000, $bet->return_cents);
        $this->assertSame('won', $bet->custom_parlay_results['legs'][0]['result']);
        $this->assertSame(4, $bet->custom_parlay_results['legs'][0]['observed']['value']);
        $this->assertSame(6, $fixture->refresh()->detail['custom_market_evidence']['attempts']);
        Http::assertSentCount(2);
    }
}
