<?php

namespace Tests\Feature;

use App\Jobs\CaptureMatchOdds;
use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Models\User;
use App\Services\FootballDataService;
use App\Services\FootballRecommendationReviewService;
use App\Services\NflDataService;
use App\Services\OddsHistoryService;
use App\Services\ParlayCatalogService;
use App\Services\PortfolioRecommendationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OddsHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function quote(CarbonImmutable $time, float $odds, string $book = 'Casa A', array $leg = []): array
    {
        return [...['market' => 'moneyline', 'selection' => 'home', 'line' => null], ...$leg,
            'odds' => $odds, 'bookmaker' => $book, 'observed_at' => $time->toIso8601String()];
    }

    public function test_provider_parsers_preserve_all_bookmakers_and_history_is_separated_by_league(): void
    {
        $now = CarbonImmutable::parse('2026-12-31 16:00:00', 'UTC');
        $this->travelTo($now);
        $game = NflGame::factory()->create(['kickoff_at' => $now->addHours(3)]);
        $fixture = FootballFixture::factory()->create(['kickoff_at' => $game->kickoff_at]);
        $this->assertSame($game->id, $fixture->id);
        $books = fn (string $market): array => [
            ['id' => 1, 'name' => 'Casa A', 'bets' => [['name' => $market, 'values' => [['value' => 'Home', 'odd' => '2.10'], ['value' => 'Away', 'odd' => '1.80']]]]],
            ['id' => 2, 'name' => 'Casa B', 'bets' => [['name' => $market, 'values' => [['value' => 'Home', 'odd' => '2.00'], ['value' => 'Away', 'odd' => '1.95']]]]],
        ];
        $rows = [['game' => ['id' => $game->external_id], 'update' => $now->subHour()->toIso8601String(), 'bookmakers' => $books('Home/Away')]];
        $data = app(NflDataService::class)->odds($rows, $game, $now->toIso8601String());
        $this->assertCount(2, $data['markets']);
        app(NflDataService::class)->odds($rows, $game, $now->toIso8601String());
        app(FootballDataService::class)->odds([['fixture' => ['id' => $fixture->external_id], 'update' => $now->subHour()->toIso8601String(), 'bookmakers' => $books('Match Winner')]], $fixture, [], $now->toIso8601String());
        $this->assertDatabaseCount('odds_captures', 2);
        $this->assertDatabaseCount('odds_observations', 8);
        $history = app(OddsHistoryService::class);
        $history->record($game, [$this->quote($now, 1.90), $this->quote($now, 2.05, 'Casa B')], $now->toIso8601String());
        $this->assertDatabaseCount('odds_observations', 10);
        Http::preventStrayRequests();
        $selection = OddsHistoryService::selectionKey($this->quote($now, 1.90));
        $this->getJson(route('odds-history.show', ['league' => 'nfl', 'match' => $game->id, 'selection' => $selection]))
            ->assertOk()->assertJsonCount(2, 'series')->assertJsonPath('series.0.bookmaker', 'Casa B')
            ->assertJsonPath('series.1.first_odds', 2.1)->assertJsonPath('series.1.last_odds', 1.9);
        $this->getJson(route('odds-history.show', ['league' => 'football', 'match' => $fixture->id]))
            ->assertOk()->assertJsonCount(2, 'selections')->assertJsonPath('selections.0.market', 'result_1x2');
        $this->getJson(route('odds-history.show', ['league' => 'football', 'match' => $fixture->id, 'selection' => $selection]))
            ->assertOk()->assertJsonCount(0, 'series');
        $this->getJson(route('odds-history.show', ['league' => 'nfl', 'match' => $game->id, 'selection' => 'invalid']))->assertUnprocessable();
    }

    public function test_clv_uses_exact_line_bookmaker_and_registered_price_and_excludes_retrospectives(): void
    {
        $kickoff = CarbonImmutable::parse('2027-01-01 01:15:00', 'UTC');
        $published = $kickoff->subHours(4);
        $this->travelTo($published);
        $game = NflGame::factory()->create(['kickoff_at' => $kickoff]);
        $analysis = GameAnalysis::factory()->create(['nfl_game_id' => $game->id, 'generated_at' => $published, 'input_snapshot' => ['match' => ['kickoff_at' => $kickoff->toIso8601String()]]]);
        $pick = GamePick::factory()->create(['game_analysis_id' => $analysis->id, 'odds' => 2.0, 'bookmaker' => 'Casa A', 'legs' => [$this->quote($published, 2.0)]]);
        $missing = GamePick::factory()->create(['game_analysis_id' => $analysis->id, 'market' => 'total', 'selection' => 'over', 'line' => 45.5, 'odds' => 1.95, 'bookmaker' => 'Casa A', 'fingerprint' => 'missing']);
        $snapshot = app(PortfolioRecommendationService::class)->resolve('nfl', $pick->id);
        $bet = PersonalBet::factory()->create(['nfl_pick_id' => $pick->id, 'recommendation_snapshot' => $snapshot, 'odds' => '2.10', 'placed_bookmaker' => 'Casa B']);
        $history = app(OddsHistoryService::class);
        $history->record($game, [$this->quote($published, 2.0), $this->quote($published, 2.1, 'Casa B')], $published->toIso8601String());
        $closing = $kickoff->subMinutes(20);
        $this->travelTo($closing);
        $history->record($game, [$this->quote($closing->subMinutes(5), 1.8), $this->quote($closing->subMinutes(5), 2.0, 'Casa B'), $this->quote($closing, 1.7, 'Casa A', ['market' => 'total', 'selection' => 'over', 'line' => 46.5])], $closing->toIso8601String());
        $this->assertSame(-10.0, app(OddsHistoryService::class)->pickComparison($pick)['movement']);
        $this->travelTo($kickoff->subMinutes(10));
        $laterBet = PersonalBet::factory()->create(['nfl_pick_id' => $pick->id, 'recommendation_snapshot' => $snapshot, 'odds' => '2.20', 'placed_bookmaker' => 'Casa B']);
        $this->travelTo($kickoff->addHours(3));
        $game->update(['status' => 'FT']);
        $pick->unsetRelation('gameAnalysis');
        $missing->unsetRelation('gameAnalysis');
        $history = app(OddsHistoryService::class);
        $this->assertSame(11.11, $history->pickComparison($pick)['clv']);
        $this->assertSame('observed', $history->pickComparison($pick)['closing_origin']);
        $this->assertSame('unavailable', $history->pickComparison($missing)['status']);
        $this->assertSame(5.0, $history->personalComparison($bet)['clv']);
        $this->assertSame('placed', $history->personalComparison($bet)['bookmaker_basis']);
        $this->assertSame('unavailable', $history->personalComparison($laterBet)['status']);
        $bet->update(['status' => 'won']);
        $this->assertTrue($bet->price_recorded_at->eq($published));
        $bet->update(['odds' => '2.20']);
        $this->assertSame('retrospective', $history->personalComparison($bet)['status']);
        $analysis->update(['generated_at' => $kickoff->addMinute()]);
        $pick->unsetRelation('gameAnalysis');
        $this->assertSame('retrospective', $history->pickComparison($pick)['status']);
    }

    public function test_historical_recovery_rejects_stale_and_post_kickoff_prices(): void
    {
        $kickoff = CarbonImmutable::parse('2027-01-01 01:15:00', 'UTC');
        $this->travelTo($kickoff->addHours(4));
        $game = NflGame::factory()->create(['kickoff_at' => $kickoff, 'status' => 'FT']);
        $analysis = GameAnalysis::factory()->create(['nfl_game_id' => $game->id, 'generated_at' => $kickoff->subDay()]);
        $pick = GamePick::factory()->create(['game_analysis_id' => $analysis->id, 'odds' => 2.0, 'bookmaker' => 'Casa A']);
        $history = app(OddsHistoryService::class);
        $received = now()->toIso8601String();
        $this->assertSame(1, $history->record($game, [$this->quote($kickoff->subHours(8), 1.8), $this->quote($kickoff->addMinute(), 1.5)], $received));
        $this->assertSame('unavailable', app(OddsHistoryService::class)->pickComparison($pick)['status']);
        $history->record($game, [$this->quote($kickoff->subMinute(), 1.6)], $received);
        $comparison = app(OddsHistoryService::class)->pickComparison($pick);
        $this->assertSame('recovered', $comparison['closing_origin']);
        $this->assertSame(25.0, $comparison['clv']);
        $this->assertSame(['clv_count' => 1, 'clv_average' => 25.0, 'clv_positive' => 1], $history->summarize([$comparison, ['status' => 'unavailable', 'clv' => null]]));
    }

    public function test_scheduler_prioritizes_capture_near_kickoff_and_avoids_duplicate_capture(): void
    {
        $now = CarbonImmutable::parse('2026-12-31 16:00:00', 'UTC');
        $this->travelTo($now);
        config(['pixelstats.sports.key' => 'test', 'pixelstats.sports.daily_limit' => 100]);
        Queue::fake();
        $game = NflGame::factory()->create(['kickoff_at' => $now->addMinutes(20)]);
        $this->artisan('pixelstats:odds-history', ['--league' => 'nfl'])->assertSuccessful();
        Queue::assertPushed(CaptureMatchOdds::class, fn ($job) => $job->matchId === $game->id && $job->closing && ! $job->recover);
        app(OddsHistoryService::class)->record($game, [$this->quote($now, 2.0)], $now->toIso8601String());
        $this->artisan('pixelstats:odds-history', ['--league' => 'nfl'])->assertSuccessful();
        Queue::assertPushed(CaptureMatchOdds::class, 1);
    }

    public function test_reprogrammed_football_quotes_remain_bound_to_original_kickoff_during_backfill_and_catalog(): void
    {
        $now = CarbonImmutable::parse('2027-01-01 12:00:00', 'UTC');
        $this->travelTo($now);
        config(['pixelstats.football.key' => 'test']);
        $original = $now->addHours(2);
        $newKickoff = $now->addHours(4);
        $quote = $this->quote($now, 2.0, 'Casa A', ['market' => 'result_1x2']);
        $fixture = FootballFixture::factory()->create(['kickoff_at' => $original, 'detail' => ['odds' => ['markets' => [$quote]], 'updates' => ['odds' => $now->toIso8601String()]]]);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $now, 'input_snapshot' => ['kickoff_at' => $original->toIso8601String(), 'available_markets' => [$quote]]]);
        $pick = FootballPick::factory()->for($analysis)->create(['legs' => [$quote]]);
        Http::preventStrayRequests();
        Http::fake(['v3.football.api-sports.io/fixtures*' => Http::response(['errors' => [], 'response' => [[
            'fixture' => ['id' => $fixture->external_id, 'timestamp' => $newKickoff->timestamp, 'status' => ['short' => 'NS']],
            'league' => ['id' => 39, 'season' => $fixture->season],
            'teams' => ['home' => ['id' => $fixture->homeTeam->external_id, 'name' => $fixture->homeTeam->name], 'away' => ['id' => $fixture->awayTeam->external_id, 'name' => $fixture->awayTeam->name]],
        ]]])]);
        $this->travel(1)->minutes();
        app(FootballDataService::class)->syncDate($now->toDateString());
        $fixture->refresh();
        $this->assertTrue($newKickoff->eq($fixture->kickoff_at));
        $this->assertSame($original->toIso8601String(), $fixture->detail['updates']['odds_kickoff_at']);
        $this->assertSame([], app(ParlayCatalogService::class)->catalog($fixture)['quotes']);
        $this->assertSame('unknown', app(FootballRecommendationReviewService::class)->review($fixture, $analysis->fresh('picks'))['picks'][$pick->id]['status']);

        $this->artisan('pixelstats:odds-history', ['--league' => 'football', '--backfill' => true])->assertSuccessful();
        foreach (['saved', 'analysis'] as $origin) {
            $this->assertDatabaseHas('odds_captures', ['league' => 'football', 'match_id' => $fixture->id, 'origin' => $origin, 'kickoff_at' => $original->toDateTimeString()]);
        }
        $this->assertFalse(app(OddsHistoryService::class)->captures($fixture)->exists());
        app(OddsHistoryService::class)->record($fixture, [[...$quote, 'observed_at' => now()->toIso8601String(), 'odds' => 1.8]], now()->toIso8601String());
        $catalog = app(ParlayCatalogService::class)->catalog($fixture->fresh());
        $this->assertSame(1.8, $catalog['quotes'][0]['odds']);
        $this->assertFalse($catalog['quotes'][0]['recommended']);
        Http::assertSentCount(1);
    }

    public function test_portfolio_clv_is_consistent_for_month_year_and_lifetime_with_only_valid_comparisons(): void
    {
        $user = User::factory()->create();
        $history = app(OddsHistoryService::class);
        foreach ([['2026-12-20', '2.20'], ['2027-01-10', '2.40'], ['2027-02-10', '1.80']] as $index => [$date, $odds]) {
            $kickoff = CarbonImmutable::parse($date.' 18:00:00', 'UTC');
            $registered = $kickoff->subHours(2);
            $this->travelTo($registered);
            $game = NflGame::factory()->create(['kickoff_at' => $kickoff]);
            $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $registered]);
            $pick = GamePick::factory()->for($analysis)->create(['bookmaker' => 'Casa A', 'odds' => 2.0]);
            $snapshot = app(PortfolioRecommendationService::class)->resolve('nfl', $pick->id);
            $attributes = $index === 2 ? ['custom_parlay_snapshot' => ['legs' => [[
                'league' => 'nfl', 'match_id' => $game->id, 'match' => ['kickoff_at' => $kickoff->toIso8601String()],
                'market' => 'moneyline', 'selection' => 'home', 'bookmaker' => 'Casa A',
            ]]]] : ['nfl_pick_id' => $pick->id, 'recommendation_snapshot' => $snapshot];
            PersonalBet::factory()->for($user)->create(['odds' => $odds, 'placed_bookmaker' => 'Casa A', 'bet_timezone' => 'UTC', ...$attributes]);
            PersonalBet::factory()->for($user)->create(['odds' => '9.00', 'placed_bookmaker' => 'Casa sin referencia', 'nfl_pick_id' => $pick->id, 'recommendation_snapshot' => $snapshot]);
            $closing = $kickoff->subMinutes(15);
            $this->travelTo($closing);
            $history->record($game, [$this->quote($closing, 2.0)], $closing->toIso8601String());
            $this->travelTo($kickoff->addHours(3));
            $game->update(['status' => 'FT']);
            PersonalBet::factory()->for($user)->create(['odds' => '9.00', 'placed_bookmaker' => 'Casa A', 'nfl_pick_id' => $pick->id, 'recommendation_snapshot' => $snapshot]);
        }
        $this->travelTo(CarbonImmutable::parse('2027-03-01 12:00:00', 'UTC'));
        Http::preventStrayRequests();
        $this->actingAs($user)->get(route('portfolio.index', ['month' => '2027-01']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('monthly.clv_count', 1)->where('monthly.clv_average', 20)->where('monthly.clv_positive', 1)
            ->where('annual.clv_count', 2)->where('annual.clv_average', 5)->where('annual.clv_positive', 1)
            ->where('lifetime.clv_count', 3)->where('lifetime.clv_average', 6.67)->where('lifetime.clv_positive', 2));
        $this->get(route('portfolio.index', ['month' => '2027-02']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('monthly.clv_count', 1)->where('monthly.clv_average', -10)->where('monthly.clv_positive', 0));
        $this->get(route('portfolio.index', ['month' => '2026-12']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('annual.clv_count', 1)->where('annual.clv_average', 10)->where('annual.clv_positive', 1)
            ->where('lifetime.clv_count', 3)->where('lifetime.clv_average', 6.67));
        Http::assertNothingSent();
    }

    public function test_empty_and_stale_recoveries_retry_until_a_valid_capture_exists_within_the_window_and_quota(): void
    {
        $kickoff = CarbonImmutable::parse('2027-01-01 12:00:00', 'UTC');
        $this->travelTo($kickoff->addMinutes(30));
        config(['pixelstats.sports.key' => 'test', 'pixelstats.sports.daily_limit' => 100, 'pixelstats.football.key' => 'test', 'pixelstats.football.daily_limit' => 100]);
        $game = NflGame::factory()->create(['kickoff_at' => $kickoff, 'status' => 'FT']);
        $fixture = FootballFixture::factory()->create(['kickoff_at' => $kickoff, 'status' => 'FT']);
        $history = app(OddsHistoryService::class);
        $history->record($game, [], now()->toIso8601String());
        $history->record($fixture, [], now()->toIso8601String());
        $fresh = false;
        Http::fake(function ($request) use ($game, $fixture, $kickoff, &$fresh) {
            $nfl = str_contains($request->url(), 'american-football');
            $row = [
                $nfl ? 'game' : 'fixture' => ['id' => $nfl ? $game->external_id : $fixture->external_id],
                'update' => ($fresh ? $kickoff->subMinute() : $kickoff->subHours(8))->toIso8601String(),
                'bookmakers' => [['id' => 1, 'name' => 'Casa A', 'bets' => [['name' => $nfl ? 'Home/Away' : 'Match Winner', 'values' => [['value' => 'Home', 'odd' => '1.80']]]]]],
            ];

            return Http::response(['errors' => [], 'response' => [$row]]);
        });
        $this->artisan('pixelstats:odds-history', ['--sync' => true])->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertFalse($history->closingCandidates($game)->exists());
        $this->assertFalse($history->closingCandidates($fixture)->exists());
        $this->travel(15)->minutes();
        $fresh = true;
        $this->artisan('pixelstats:odds-history', ['--sync' => true])->assertSuccessful();
        Http::assertSentCount(4);
        $this->assertTrue($history->closingCandidates($game)->exists());
        $this->assertTrue($history->closingCandidates($fixture)->exists());
        $history->record($game, [], now()->toIso8601String());
        $this->artisan('pixelstats:odds-history', ['--sync' => true])->assertSuccessful();
        $this->artisan('pixelstats:odds-history', ['--recover' => true])->assertSuccessful();
        Http::assertSentCount(4);

        $this->travelTo($kickoff->addDays(2));
        $unrecovered = NflGame::factory()->create(['kickoff_at' => now()->subDay(), 'status' => 'FT']);
        $history->record($unrecovered, [], now()->toIso8601String());
        Cache::put(config('pixelstats.cache_namespace').':quota:sports:'.now('UTC')->toDateString(), 70, now()->addDay());
        $this->artisan('pixelstats:odds-history', ['--league' => 'nfl', '--recover' => true])->assertSuccessful();
        Http::assertSentCount(4);
        $this->travelTo($kickoff->addDays(10));
        $this->artisan('pixelstats:odds-history', ['--recover' => true])->assertSuccessful();
        Http::assertSentCount(4);
    }
}
