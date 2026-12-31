<?php

namespace Tests\Feature;

use App\Jobs\CaptureMatchOdds;
use App\Models\FootballFixture;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Services\FootballDataService;
use App\Services\NflDataService;
use App\Services\OddsHistoryService;
use App\Services\PortfolioRecommendationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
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
        config(['strataz.sports.key' => 'test', 'strataz.sports.daily_limit' => 100]);
        Queue::fake();
        $game = NflGame::factory()->create(['kickoff_at' => $now->addMinutes(20)]);
        $this->artisan('strataz:odds-history', ['--league' => 'nfl'])->assertSuccessful();
        Queue::assertPushed(CaptureMatchOdds::class, fn ($job) => $job->matchId === $game->id && $job->closing && ! $job->recover);
        app(OddsHistoryService::class)->record($game, [$this->quote($now, 2.0)], $now->toIso8601String());
        $this->artisan('strataz:odds-history', ['--league' => 'nfl'])->assertSuccessful();
        Queue::assertPushed(CaptureMatchOdds::class, 1);
    }
}
