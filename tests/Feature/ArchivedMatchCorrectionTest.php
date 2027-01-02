<?php

namespace Tests\Feature;

use App\Jobs\CorrectArchivedMatch;
use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Models\User;
use App\Services\FootballSettlementService;
use App\Services\PickSettlementService;
use App\Services\PortfolioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ArchivedMatchCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        config(['pixelstats.sports.key' => 'nfl-test', 'pixelstats.football.key' => 'football-test', 'pixelstats.queue_connection' => 'sync']);
        Http::preventStrayRequests();
    }

    public function test_nfl_correction_versions_the_archive_and_recalculates_picks_and_automatic_bets_only(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $game = NflGame::factory()->create([
            'status' => 'FT', 'kickoff_at' => now()->subDay(), 'finalized_at' => now()->subHours(12),
            'scores' => ['home' => ['total' => 27], 'away' => ['total' => 24]],
            'final_snapshot' => ['game' => ['scores' => ['home' => ['total' => 27], 'away' => ['total' => 24]]], 'detail' => []],
        ]);
        $original = $game->final_snapshot;
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $pick = GamePick::factory()->for($analysis)->create();
        $parlay = GamePick::factory()->for($analysis)->create(['type' => 'parlay', 'market' => 'parlay', 'fingerprint' => 'parlay', 'legs' => [
            ['market' => 'moneyline', 'selection' => 'away'], ['market' => 'total', 'selection' => 'over', 'line' => 40],
        ]]);
        $automatic = PersonalBet::factory()->create(['nfl_pick_id' => $pick->id]);
        $withoutOdds = PersonalBet::factory()->create(['nfl_pick_id' => $parlay->id, 'odds' => null]);
        $manual = PersonalBet::factory()->won()->create(['nfl_pick_id' => $pick->id, 'return_cents' => 9000]);
        $custom = PersonalBet::factory()->create(['type' => 'parlay', 'custom_parlay_snapshot' => ['legs' => [
            ['league' => 'nfl', 'match_id' => $game->id, 'match' => ['kickoff_at' => $game->kickoff_at->toIso8601String()], 'market' => 'moneyline', 'selection' => 'away'],
            ['league' => 'nfl', 'match_id' => $game->id, 'match' => ['kickoff_at' => $game->kickoff_at->toIso8601String()], 'market' => 'total', 'selection' => 'over', 'line' => 40],
        ]]]);
        DB::table('personal_bet_parlay_matches')->insert(['personal_bet_id' => $custom->id, 'league' => 'nfl', 'match_id' => $game->id]);
        app(PickSettlementService::class)->settle($game, includeRetrospective: true);
        $this->assertSame('won', $automatic->refresh()->status);
        $this->assertSame('lost', $custom->refresh()->status);

        $row = [
            'game' => ['id' => $game->external_id, 'date' => ['timestamp' => $game->kickoff_at->timestamp], 'status' => ['short' => 'FT', 'long' => 'Finished']],
            'league' => ['id' => config('pixelstats.sports.league'), 'season' => $game->season],
            'teams' => ['home' => ['id' => $game->homeTeam->external_id, 'name' => 'Home'], 'away' => ['id' => $game->awayTeam->external_id, 'name' => 'Away']],
            'scores' => ['home' => ['total' => 24], 'away' => ['total' => 27]],
        ];
        $complete = false;
        Http::fake(function ($request) use ($row, &$complete) {
            $data = match (true) {
                str_contains($request->url(), '/games?id=') => [$row],
                str_contains($request->url(), '/games/statistics/teams?') => $complete ? [
                    ['team' => ['id' => $row['teams']['home']['id']], 'statistics' => ['yards' => ['total' => 300]]],
                    ['team' => ['id' => $row['teams']['away']['id']], 'statistics' => ['yards' => ['total' => 350]]],
                ] : [],
                str_contains($request->url(), '/games/events?') => [['team' => ['id' => $row['teams']['away']['id']], 'type' => 'TD', 'player' => ['name' => 'Player'], 'score' => ['home' => 24, 'away' => 27]]],
                default => throw new \RuntimeException('Unexpected provider request.'),
            };

            return Http::response(['errors' => [], 'response' => $data]);
        });

        CorrectArchivedMatch::dispatchSync('nfl', $game->id, $admin->id);
        $this->assertSame($original, $game->refresh()->final_snapshot);
        $this->assertDatabaseCount('match_archive_corrections', 0);
        $this->assertSame('won', $automatic->refresh()->status);

        $complete = true;
        CorrectArchivedMatch::dispatchSync('nfl', $game->id, $admin->id);
        $this->assertSame(24, $game->refresh()->scores['home']['total']);
        $this->assertSame('lost', $pick->refresh()->result);
        $this->assertSame('won', $parlay->refresh()->result);
        $this->assertSame(0, $automatic->refresh()->return_cents);
        $this->assertSame('pending', $withoutOdds->refresh()->status);
        $this->assertSame('won', $custom->refresh()->status);
        $this->assertSame(10000, $custom->return_cents);
        $this->assertSame(9000, $manual->refresh()->return_cents);
        $this->assertNull($manual->automatic_settled_at);
        $this->assertSame('away', $game->post_match_review['score']['winner']);
        $this->assertSame(-5000, app(PortfolioService::class)->summary(collect([$automatic]))['net_cents']);
        $this->assertDatabaseHas('match_archive_corrections', ['league' => 'nfl', 'match_id' => $game->id, 'version' => 2, 'actor_id' => $admin->id]);
        $history = DB::table('match_archive_corrections')->first();
        $this->assertEquals($original, json_decode($history->previous_snapshot, true));
        $settledAt = $automatic->automatic_settled_at->toIso8601String();
        $this->travel(1)->hours();
        CorrectArchivedMatch::dispatchSync('nfl', $game->id, $admin->id);
        $this->assertSame($settledAt, $automatic->refresh()->automatic_settled_at->toIso8601String());
        $this->assertDatabaseCount('match_archive_corrections', 1);
    }

    public function test_football_recovers_corrected_team_statistics_and_reopens_an_automatic_bet_if_needed(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $fixture = FootballFixture::factory()->create([
            'status' => 'FT', 'kickoff_at' => now()->subDay(), 'finalized_at' => now()->subHours(12),
            'scores' => ['home' => ['total' => 1], 'away' => ['total' => 0]],
        ]);
        $home = $fixture->homeTeam->external_id;
        $away = $fixture->awayTeam->external_id;
        $row = [
            'fixture' => ['id' => $fixture->external_id, 'timestamp' => $fixture->kickoff_at->timestamp, 'status' => ['short' => 'FT', 'long' => 'Finished']],
            'league' => ['id' => 39, 'season' => $fixture->season],
            'teams' => ['home' => ['id' => $home, 'name' => 'Home'], 'away' => ['id' => $away, 'name' => 'Away']],
            'score' => ['fulltime' => ['home' => 1, 'away' => 0]], 'goals' => ['home' => 1, 'away' => 0],
            'events' => [['type' => 'Goal', 'team' => ['id' => $home]]],
            'lineups' => [['team' => ['id' => $home]], ['team' => ['id' => $away]]],
            'statistics' => [
                ['team' => ['id' => $home], 'statistics' => [['type' => 'Total Shots', 'value' => 12], ['type' => 'Shots on Goal', 'value' => 5], ['type' => 'Corner Kicks', 'value' => 6]]],
                ['team' => ['id' => $away], 'statistics' => [['type' => 'Total Shots', 'value' => 8], ['type' => 'Shots on Goal', 'value' => 3], ['type' => 'Corner Kicks', 'value' => 2]]],
            ],
        ];
        $fixture->update(['final_snapshot' => ['fixture' => $row, 'detail' => []]]);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $fixture->kickoff_at->subHour()]);
        $pick = FootballPick::factory()->for($analysis)->create(['market' => 'team_corners', 'selection' => 'over', 'line' => 5.5, 'legs' => [['market' => 'team_corners', 'selection' => 'over', 'line' => 5.5, 'team_side' => 'home']]]);
        $bet = PersonalBet::factory()->create(['football_pick_id' => $pick->id]);
        app(FootballSettlementService::class)->settle($fixture, includeRetrospective: true);
        $this->assertSame('won', $bet->refresh()->status);
        $row['statistics'][0]['statistics'][2]['value'] = null;
        Http::fake(function ($request) use (&$row) {
            $supplemental = array_map(fn (array $team): array => [...$team, 'statistics' => [$team['statistics'][2]]], $row['statistics']);

            return Http::response(['errors' => [], 'response' => str_contains($request->url(), '/fixtures/statistics?') ? $supplemental : [$row]]);
        });

        CorrectArchivedMatch::dispatchSync('football', $fixture->id, $admin->id);
        $this->assertSame('unresolved', $pick->refresh()->result);
        $this->assertSame('pending', $bet->refresh()->status);
        $this->assertNull($bet->return_cents);
        $this->assertNull($bet->automatic_settled_at);
        $this->assertSame(1, $fixture->refresh()->post_match_review['counts']['unresolved']);
        $this->assertSame(12, collect($fixture->post_match_review['statistics'])->firstWhere('label', 'Tiros totales')['home']);
        $this->assertDatabaseHas('match_archive_corrections', ['league' => 'football', 'match_id' => $fixture->id, 'version' => 2]);

        $row['statistics'][0]['statistics'][2]['value'] = 0;
        CorrectArchivedMatch::dispatchSync('football', $fixture->id, $admin->id);
        $this->assertSame('lost', $pick->refresh()->result);
        $this->assertSame('lost', $bet->refresh()->status);
        $this->assertSame(0, $bet->return_cents);
        $this->assertDatabaseHas('match_archive_corrections', ['league' => 'football', 'match_id' => $fixture->id, 'version' => 3]);
        $this->actingAs($admin)->get(route('admin.index', ['sport' => 'football', 'state' => 'archived']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('matches.data.0.archive_version', 3)->has('matches.data.0.archive_corrections', 2)
            ->where('matches.data.0.archive_corrections.0.version', 3));
    }

    public function test_only_verified_admins_can_request_corrections_with_quota_and_cooldown(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $game = NflGame::factory()->create(['status' => 'FT', 'finalized_at' => now(), 'final_snapshot' => ['detail' => []]]);
        $url = route('admin.correct-archive', ['league' => 'nfl', 'match' => $game->id]);
        $this->post($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create(['is_admin' => true]))->post($url)->assertRedirect(route('verification.notice'));
        $this->actingAs($admin)->post($url)->assertRedirect();
        $this->post($url)->assertRedirect();
        Queue::assertPushed(CorrectArchivedMatch::class, 1);
        $this->get(route('admin.index', ['state' => 'archived']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('matches.data.0.archive_version', 1));
        $this->travel(31)->minutes();
        Cache::put(config('pixelstats.cache_namespace').':quota:sports:'.now('UTC')->toDateString(), 100, now()->addDay());
        $this->post($url)->assertRedirect();
        Queue::assertPushed(CorrectArchivedMatch::class, 1);
        Http::assertNothingSent();
    }
}
